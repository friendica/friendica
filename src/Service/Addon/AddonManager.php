<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Addon\BackgroundJobs;
use Friendica\App\BaseURL;
use Friendica\Content\Item as ContentItem;
use Friendica\Core\Addon\AddonInfo;
use Friendica\Core\Addon\Exception\AddonInvalidConfigFileException;
use Friendica\Core\Addon\Exception\InvalidAddonException;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Container;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\Database;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Util\Profiler;
use Friendica\Util\Strings;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Manages the lifecycle of all addons
 *
 * @internal
 */
final class AddonManager
{
	/** The services an addon may ask for */
	public const ALLOWED_SERVICES = [
		LoggerInterface::class,
		IManageConfigValues::class,
		IManagePersonalConfigValues::class,
		L10n::class,
		BaseURL::class,
		BackgroundJobs::class,
		IHandleUserSessions::class,
		ICanSendHttpRequests::class,
		ContentItem::class,
	];

	/** @var string[] */
	private array $addons = [];

	private readonly AddonFactory $factory;

	private ?Container $container = null;

	private ?EventDispatcherInterface $eventDispatcher = null;

	public function __construct(
		private readonly string $addonPath,
		private readonly Database $database,
		private readonly IManageConfigValues $config,
		private readonly ICanCache $cache,
		private readonly LoggerInterface $logger,
		private readonly Profiler $profiler,
	) {
		$this->factory = new AddonFactory($addonPath);
	}

	public function getAddonPath(): string
	{
		return $this->addonPath;
	}

	public function addonExists(string $addonId): bool
	{
		return is_file($this->factory->getMainFile(Strings::sanitizeFilePathItem($addonId)));
	}

	/**
	 * Initializes the enabled addons that have a bootstrap.php and registers their listeners.
	 *
	 * A broken addon is logged and skipped. Addons without a bootstrap.php are still driven by the hooks.
	 */
	public function bootAddons(Container $container, EventDispatcherInterface $eventDispatcher): void
	{
		$this->container       = $container;
		$this->eventDispatcher = $eventDispatcher;

		foreach ($this->addons as $addonId) {
			try {
				$addon = $this->factory->create($addonId);

				if ($addon instanceof AddonProxy) {
					$this->boot($addonId, $addon);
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
		if (!$this->isAddonEnabled($addonId)) {
			$this->logger->notice('Dropping job {job} of addon {addon}, which is not enabled', ['addon' => $addonId, 'job' => $job]);

			return;
		}

		$addon = $this->factory->create($addonId);
		$jobs  = [];

		if ($addon instanceof AddonProxy) {
			$this->boot($addonId, $addon);
			$jobs = $addon->getJobs();
		}

		if (!isset($jobs[$job])) {
			$this->logger->warning('Dropping unknown job {job} of addon {addon}', ['addon' => $addonId, 'job' => $job]);

			return;
		}

		$jobs[$job](...$args);
	}

	/**
	 * @throws \Throwable if the addon can't be started
	 */
	private function boot(string $addonId, AddonProxy $addon): void
	{
		if ($addon->isInitialized()) {
			return;
		}

		if ($this->container === null || $this->eventDispatcher === null) {
			throw new \LogicException('Addons can only be started after bootAddons() was called.');
		}

		$services = $addon->getRequiredDependencies();
		$denied   = array_diff($services, self::ALLOWED_SERVICES);

		if ($denied !== []) {
			throw new \UnexpectedValueException('Addons may not use these services: ' . implode(', ', $denied));
		}

		// Check all listeners before the addon is started, so a broken one is skipped as a whole
		$listeners = $addon->getListeners();
		$addon->getJobs();

		$addon->init(new AddonContainer($this->container, $services, [BackgroundJobs::class => new AddonJobQueue($addonId)]));

		foreach ($listeners as $eventName => $listener) {
			$this->eventDispatcher->addListener($eventName, $listener);
		}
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
	 * @return bool true on success or false on failure
	 */
	public function installAddon(string $addonId): bool
	{
		$addonId = Strings::sanitizeFilePathItem($addonId);

		$file = $this->factory->getMainFile($addonId);

		// silently fail if addon was removed or if $addonId is funky
		if (!file_exists($file)) {
			return false;
		}

		$this->logger->debug("Addon {addon}: {action}", ['action' => 'install', 'addon' => $addonId]);

		$timestamp = @filemtime($file);

		try {
			$addon = $this->factory->create($addonId);

			if ($addon instanceof AddonProxy) {
				$this->boot($addonId, $addon);
			}
		} catch (\Throwable $th) {
			$this->logger->error('Addon {addon} could not be started', ['addon' => $addonId, 'exception' => $th]);

			return false;
		}

		if (!$addon->load()) {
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
	 */
	public function uninstallAddon(string $addonId): void
	{
		$addonId = Strings::sanitizeFilePathItem($addonId);

		$this->logger->debug("Addon {addon}: {action}", ['action' => 'uninstall', 'addon' => $addonId]);
		$this->config->delete('addons', $addonId);

		try {
			$addon = $this->factory->create($addonId);

			if ($addon instanceof AddonProxy) {
				$this->boot($addonId, $addon);
			}
		} catch (\Throwable $th) {
			$this->logger->error('Addon {addon} could not be started', ['addon' => $addonId, 'exception' => $th]);
			$addon = null;
		}

		$addon?->uninstall();

		// Remove registered hooks for the addon
		// Handles both relative and absolute file paths
		$condition = ['`file` LIKE ?', "%/$addonId/$addonId.php"];

		$result = $this->database->delete('hook', $condition);

		if ($result) {
			$this->cache->delete('routerDispatchData');
		}

		$this->addons = array_values(array_diff($this->addons, [$addonId]));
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

			$file = $this->factory->getMainFile($addonId);

			if (!file_exists($file)) {
				continue;
			}

			if (array_key_exists('last_update', $data) && intval($data['last_update']) === filemtime($file)) {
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
