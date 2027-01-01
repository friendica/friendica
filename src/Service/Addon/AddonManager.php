<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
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
use Psr\Clock\ClockInterface;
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

	/** What an addon with a bootstrap.php may ask for: contract => service of the core */
	public const SERVICES = [
		LoggerInterface::class        => LoggerInterface::class,
		ClockInterface::class         => ClockInterface::class,
		Service\Config::class         => IManageConfigValues::class,
		Service\PersonalConfig::class => IManagePersonalConfigValues::class,
		Service\UserSession::class    => IHandleUserSessions::class,
		Service\L10n::class           => L10n::class,
		Service\BaseUrl::class        => BaseURL::class,
		Service\HttpClient::class     => ICanSendHttpRequests::class,
		Service\ContentItem::class    => Service\ContentItem::class,
		Service\Templates::class      => Service\Templates::class,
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

		$timestamp   = @filemtime($this->factory->getMainFile($addonId));
		$isBootstrap = $this->factory->hasBootstrap($addonId);

		try {
			$addon = $this->factory->create($addonId);

			if (!$addon->load()) {
				return false;
			}

			if ($addon instanceof AddonProxy) {
				// Fails here for a listener that can't be called, before anything is changed
				$addon->getListeners();
				$this->initAddon($addon);
				// Rows of an older, hook-based version of the addon must not stay
				$this->hookRegistry->deleteByAddon($addonId);
				$addon->install();
			}
		} catch (\Throwable $e) {
			// An addon with a <name>.php passes its exceptions on, as it always did
			if (!$isBootstrap && !$e instanceof \Error) {
				throw $e;
			}

			$this->logger->error('Addon {addon} could not be loaded', ['addon' => $addonId, 'exception' => $e]);

			return false;
		}

		if (!$addon instanceof AddonProxy) {
			$addon->install();
		}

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

		try {
			$addon = $this->factory->create($addonId);

			if ($addon instanceof AddonProxy) {
				$this->initAddon($addon);
			}

			// A missing or unreadable file is no reason to stop, the addon is removed anyway
			$addon->load();
			$addon->uninstall();
		} catch (\Throwable $e) {
			if (!$this->factory->hasBootstrap($addonId)) {
				throw $e;
			}

			// A broken addon must not stay enabled, it can't clean up after itself
			$this->logger->error('Addon {addon} could not be uninstalled', ['addon' => $addonId, 'exception' => $e]);
		}

		// The addon stays enabled if its uninstall function throws, e.g. because its storage backend is in use
		$this->config->delete('addons', $addonId);

		// Remove registered hooks for the addon
		$this->hookRegistry->deleteByAddon($addonId);

		$this->addons = array_values(array_diff($this->addons, [$addonId]));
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

				$this->assertServicesAllowed($addon);

				// Check all listeners before one is registered, so a broken addon is skipped as a whole
				foreach ($addon->getListeners() as $eventName => $listener) {
					$eventDispatcher->addListener($eventName, $this->wrapListener($addonId, $addon, $listener));
				}
			} catch (\Throwable $th) {
				$this->logger->error('Addon {addon} could not be started', ['addon' => $addonId, 'exception' => $th]);
			}
		}
	}

	private function wrapListener(string $addonId, AddonProxy $addon, callable $listener): \Closure
	{
		return function (object $event, string $eventName, EventDispatcherInterface $dispatcher) use ($addonId, $addon, $listener): void {
			// The failure has been logged already, not once more for every event
			if ($addon->hasFailed()) {
				return;
			}

			// initAddon() has caused this event, it must not start the addon once more
			if ($addon->isStarting()) {
				return;
			}

			try {
				$this->initAddon($addon);
			} catch (\Throwable $th) {
				$this->logger->error('Addon {addon} could not be started', ['addon' => $addonId, 'exception' => $th]);

				return;
			}

			$listener($event, $eventName, $dispatcher);
		};
	}

	/**
	 * @throws \Throwable what initAddon() of the addon has thrown, or if the addon asks for a service it may not use
	 */
	private function initAddon(AddonProxy $addon): void
	{
		if ($this->container === null) {
			throw new \LogicException('Addons have to be booted before one of them can be started');
		}

		$this->assertServicesAllowed($addon);

		$services = array_intersect_key(self::SERVICES, array_flip($addon->getRequiredDependencies()));

		$addon->init(new AddonContainer($this->container, $services));
	}

	/**
	 * @throws \UnexpectedValueException if the addon asks for a service it may not use
	 */
	private function assertServicesAllowed(AddonProxy $addon): void
	{
		$denied = array_diff($addon->getRequiredDependencies(), array_keys(self::SERVICES));

		if ($denied !== []) {
			throw new \UnexpectedValueException('Addons may not use these services: ' . implode(', ', $denied));
		}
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

			try {
				$this->uninstallAddon($addonId);
			} catch (\Throwable $th) {
				// Install it anyway, otherwise every following reload fails as well
				$this->logger->warning('Addon {addon} could not be uninstalled for the reload', ['addon' => $addonId, 'exception' => $th]);

				// The new version registers its own hooks
				$this->hookRegistry->deleteByAddon($addonId);
			}

			// After a failed uninstall the addon stays enabled, even if the installation fails too
			if (!$this->installAddon($addonId) && !$this->isAddonEnabled($addonId)) {
				$this->logger->warning('Addon {addon} has been disabled, it could not be installed again', ['addon' => $addonId]);
			}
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
