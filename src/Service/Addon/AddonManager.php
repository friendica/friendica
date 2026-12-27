<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\App\BaseURL;
use Friendica\Contracts\Service;
use Friendica\Core\Addon\AddonHelper;
use Friendica\Core\Addon\AddonInfo;
use Friendica\Core\Addon\Exception\AddonInvalidConfigFileException;
use Friendica\Core\Addon\Exception\InvalidAddonException;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Container;
use Friendica\Core\Hooks\HookRegistry;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Util\Profiler;
use Friendica\Util\Strings;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * helper functions to handle addons
 *
 * @internal
 */
final class AddonManager implements AddonHelper
{
	/** @var string[] */
	private array $addons = [];

	private ?Container $container = null;

	/** What an addon may ask for: contract => service of the core */
	public const SERVICES = [
		LoggerInterface::class        => LoggerInterface::class,
		Service\Config::class         => IManageConfigValues::class,
		Service\PersonalConfig::class => IManagePersonalConfigValues::class,
		Service\UserSession::class    => IHandleUserSessions::class,
		Service\L10n::class           => L10n::class,
		Service\BaseUrl::class        => BaseURL::class,
		Service\HttpClient::class     => ICanSendHttpRequests::class,
		Service\ContentItem::class    => Service\ContentItem::class,
		Service\Templates::class      => Service\Templates::class,
		Service\BackgroundJobs::class => AddonJobQueue::class,
	];

	public function __construct(
		private readonly AddonFactory $factory,
		private readonly HookRegistry $hookRegistry,
		private readonly IManageConfigValues $config,
		private readonly LoggerInterface $logger,
		private readonly Profiler $profiler,
	) {}
	/**
	 * Returns the absolute path to the addon folder
	 *
	 * e.g. `/var/www/html/addon`
	 */
	public function getAddonPath(): string
	{
		return $this->factory->getAddonPath();
	}

	/**
	 * Returns the list of available addons.
	 *
	 * This list is made from scanning the addon/ folder.
	 * Unsupported addons are excluded unless they already are enabled or system.show_unsupported_addon is set.
	 *
	 * @return string[]
	 */
	public function getAvailableAddons(): array
	{
		$dirs = scandir($this->getAddonPath());

		if (!is_array($dirs)) {
			return [];
		}

		$files = [];

		foreach ($dirs as $dirname) {
			// ignore hidden files and folders
			if (str_starts_with($dirname, '.')) {
				continue;
			}

			if (!is_dir($this->getAddonPath() . '/' . $dirname)) {
				continue;
			}

			$files[] = $dirname;
		}

		$addons = [];

		foreach ($files as $addonId) {
			try {
				$addonInfo = $this->getAddonInfo($addonId);
			} catch (InvalidAddonException $th) {
				$this->logger->error('Invalid addon found: ' . $addonId, ['exception' => $th]);

				// skip invalid addons
				continue;
			}

			if (
				$this->config->get('system', 'show_unsupported_addons')
				|| strtolower($addonInfo->getStatus()) !== 'unsupported'
				|| $this->isAddonEnabled($addonId)
			) {
				$addons[] = $addonId;
			}
		}

		return $addons;
	}

	/**
	 * Installs an addon.
	 *
	 * @param string $addonId name of the addon
	 *
	 * @return bool true on success or false on failure
	 */
	public function installAddon(string $addonId): bool
	{
		$addonId = Strings::sanitizeFilePathItem($addonId);

		// silently fail if addon was removed or if $addonId is funky
		if (!$this->factory->addonExists($addonId)) {
			return false;
		}

		$this->logger->debug("Addon {addon}: {action}", ['action' => 'install', 'addon' => $addonId]);

		$timestamp = @filemtime($this->factory->getMainFile($addonId));

		try {
			$addon = $this->factory->create($addonId);

			if (!$addon->load()) {
				return false;
			}

			if ($addon instanceof AddonProxy) {
				$this->initAddon($addonId, $addon);
				// Rows of an older, hook-based version of the addon must not stay
				$this->hookRegistry->deleteByAddon($addonId);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Addon {addon} could not be loaded', ['addon' => $addonId, 'exception' => $e]);

			return false;
		}

		$addon->install();

		$this->config->set('addons', $addonId, [
			'last_update' => $timestamp,
			'admin'       => $addon->hasAdminSettings(),
		]);

		if (!$this->isAddonEnabled($addonId)) {
			$this->addons[] = $addonId;
		}

		return true;
	}

	/**
	 * Uninstalls an addon.
	 *
	 * @param string $addonId name of the addon
	 */
	public function uninstallAddon(string $addonId): void
	{
		$addonId = Strings::sanitizeFilePathItem($addonId);

		$this->logger->debug("Addon {addon}: {action}", ['action' => 'uninstall', 'addon' => $addonId]);
		$this->config->delete('addons', $addonId);

		$addon = $this->factory->create($addonId);

		if ($addon instanceof AddonProxy) {
			$this->initAddon($addonId, $addon);
		}

		// A missing or unreadable file is no reason to stop, the addon is removed anyway
		$addon->load();
		$addon->uninstall();

		// Remove registered hooks for the addon
		$this->hookRegistry->deleteByAddon($addonId);

		$this->addons = array_values(array_diff($this->addons, [$addonId]));
	}

	public function isBootstrapAddon(string $addonId): bool
	{
		return $this->factory->hasBootstrap(Strings::sanitizeFilePathItem($addonId));
	}

	/**
	 * Registers the listeners of the enabled addons with a bootstrap.php. A broken addon is logged and skipped.
	 */
	public function bootAddons(Container $container, EventDispatcherInterface $eventDispatcher): void
	{
		// The container of the request, it knows the rules added after this manager was created
		$this->container = $container;

		foreach ($this->addons as $addonId) {
			if (!$this->factory->hasBootstrap($addonId)) {
				continue;
			}

			try {
				$addon = $this->factory->create($addonId);

				if (!$addon instanceof AddonProxy) {
					continue;
				}

				$this->services($addon);

				// Check all listeners before one is registered, so a broken addon is skipped as a whole
				foreach ($addon->getListeners() as $eventName => $listener) {
					$eventDispatcher->addListener($eventName, $this->wrapListener($addonId, $addon, $listener));
				}
			} catch (\Throwable $th) {
				$this->logger->error('Addon {addon} could not be started', ['addon' => $addonId, 'exception' => $th]);
			}
		}
	}

	/**
	 * Runs a queued job of an addon. The job of a disabled addon or an unknown job is dropped.
	 *
	 * @param list<mixed> $args
	 *
	 * @throws \Throwable if the addon can't be started or the job fails
	 */
	public function runJob(string $addonId, string $job, array $args): void
	{
		$addon = $this->isAddonEnabled($addonId) && $this->factory->hasBootstrap($addonId) ? $this->factory->create($addonId) : null;
		$jobs  = $addon instanceof AddonProxy ? $addon->getJobs() : [];

		if (!$addon instanceof AddonProxy || !isset($jobs[$job])) {
			$this->logger->notice('Dropping job {job} of addon {addon}', ['addon' => $addonId, 'job' => $job]);

			return;
		}

		$this->initAddon($addonId, $addon);

		$jobs[$job](...$args);
	}

	private function wrapListener(string $addonId, AddonProxy $addon, callable $listener): \Closure
	{
		return function (object $event, string $eventName, EventDispatcherInterface $dispatcher) use ($addonId, $addon, $listener): void {
			// The failure has been logged already, not once more for every event
			if ($addon->hasFailed()) {
				return;
			}

			try {
				$this->initAddon($addonId, $addon);
			} catch (\Throwable $th) {
				$this->logger->error('Addon {addon} could not be started', ['addon' => $addonId, 'exception' => $th]);

				return;
			}

			$listener($event, $eventName, $dispatcher);
		};
	}

	private function initAddon(string $addonId, AddonProxy $addon): void
	{
		if ($addon->isInitialized()) {
			return;
		}

		if ($this->container === null) {
			throw new \LogicException('Addons have to be booted before one of them can be started');
		}

		$addon->init(new AddonContainer($this->container, $this->services($addon), [
			Service\BackgroundJobs::class => new AddonJobQueue($addonId),
		]));
	}

	/**
	 * @return array<class-string, class-string> requested contract => service of the core
	 *
	 * @throws \UnexpectedValueException if the addon asks for a service it may not use
	 */
	private function services(AddonProxy $addon): array
	{
		$requested = $addon->getRequiredDependencies();
		$denied    = array_diff($requested, array_keys(self::SERVICES));

		if ($denied !== []) {
			throw new \UnexpectedValueException('Addons may not use these services: ' . implode(', ', $denied));
		}

		return array_intersect_key(self::SERVICES, array_flip($requested));
	}

	/**
	 * Load addons.
	 *
	 * @internal
	 */
	public function loadAddons(): void
	{
		$this->addons = array_keys(array_filter($this->config->get('addons') ?? []));
	}

	/**
	 * Reload (uninstall and install) all installed and modified addons.
	 */
	public function reloadAddons(): void
	{
		$addons = array_filter($this->config->get('addons') ?? []);

		foreach ($addons as $addonName => $data) {
			$addonId = Strings::sanitizeFilePathItem(trim((string) $addonName));

			if (!$this->factory->addonExists($addonId)) {
				continue;
			}

			if (array_key_exists('last_update', $data) && intval($data['last_update']) === filemtime($this->factory->getMainFile($addonId))) {
				// Addon unmodified, skipping
				continue;
			}

			$this->logger->debug("Addon {addon}: {action}", ['action' => 'reload', 'addon' => $addonId]);

			$this->uninstallAddon($addonId);
			$this->installAddon($addonId);
		}
	}

	/**
	 * Get the comment block of an addon as value object.
	 *
	 * @throws \Friendica\Core\Addon\Exception\InvalidAddonException if there is an error with the addon file
	 */
	public function getAddonInfo(string $addonId): AddonInfo
	{
		$default = [
			'id'   => $addonId,
			'name' => $addonId,
		];

		$addonFile = $this->factory->getMainFile($addonId);

		if (!is_file($addonFile)) {
			return AddonInfo::fromArray($default);
		}

		$this->profiler->startRecording('file');

		$raw = file_get_contents($addonFile);

		$this->profiler->stopRecording();

		if ($raw === false) {
			throw new InvalidAddonException('Could not read addon file: ' . $addonFile);
		}

		$result = preg_match("|/\*.*\*/|msU", $raw, $matches);

		if ($result === false || $result === 0 || count($matches) < 1) {
			throw new InvalidAddonException('Could not find valid comment block in addon file: ' . $addonFile);
		}

		return AddonInfo::fromString($addonId, $matches[0]);
	}

	/**
	 * Returns a dependency config array for a given addon
	 *
	 * This will load a potential config-file from the static directory, like `addon/{addonId}/static/dependencies.config.php`
	 *
	 * @throws AddonInvalidConfigFileException If the config file doesn't return an array
	 *
	 * @return array the config as array or empty array if no config file was found
	 */
	public function getAddonDependencyConfig(string $addonId): array
	{
		$addonId = Strings::sanitizeFilePathItem(trim($addonId));

		$configFile = $this->getAddonPath() . '/' . $addonId . '/static/dependencies.config.php';

		if (!file_exists($configFile)) {
			return [];
		}

		$config = include($configFile);

		if (!is_array($config)) {
			throw new AddonInvalidConfigFileException('Error loading config file ' . $configFile);
		}

		return $config;
	}

	/**
	 * Checks if the provided addon is enabled
	 */
	public function isAddonEnabled(string $addonId): bool
	{
		return in_array($addonId, $this->addons);
	}

	/**
	 * Returns a list with the IDs of the enabled addons
	 *
	 * @return string[]
	 */
	public function getEnabledAddons(): array
	{
		return $this->addons;
	}

	/**
	 * Returns a list with the IDs of the non-hidden enabled addons
	 *
	 * @return string[]
	 */
	public function getVisibleEnabledAddons(): array
	{
		$visible_addons = [];
		$addons         = array_filter($this->config->get('addons') ?? []);

		foreach ($addons as $name => $data) {
			$visible_addons[] = $name;
		}

		return $visible_addons;
	}

	/**
	 * Returns a list with the IDs of the enabled addons that provides admin settings.
	 *
	 * @return string[]
	 */
	public function getEnabledAddonsWithAdminSettings(): array
	{
		$addons_admin = [];
		$addons       = array_filter($this->config->get('addons') ?? []);

		ksort($addons);

		foreach ($addons as $name => $data) {
			if (array_key_exists('admin', $data) && $data['admin'] === true) {
				$addons_admin[] = $name;
			}
		}

		return $addons_admin;
	}
}
