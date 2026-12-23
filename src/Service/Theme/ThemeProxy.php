<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Theme;

use Friendica\Theme\Event\ThemeStartEvent;
use Friendica\Theme\InitializesPage;
use Friendica\Theme\InstallableTheme;
use Friendica\Theme\ProvidesThemeAdminSettings;
use Friendica\Theme\ProvidesThemeSettings;
use Friendica\Theme\ThemeBootstrap;
use Psr\Container\ContainerInterface;

/**
 * A theme with a bootstrap.php
 *
 * @internal
 */
final class ThemeProxy implements ManagedTheme
{
	private bool $isInitialized = false;

	private bool $isPageInitialized = false;

	private ?\Throwable $initError = null;

	public function __construct(private readonly ThemeBootstrap $bootstrap) {}

	public function load(): bool
	{
		// The factory already loaded the bootstrap file
		return true;
	}

	/**
	 * @return class-string[]
	 */
	public function getRequiredDependencies(): array
	{
		return $this->bootstrap->getRequiredDependencies();
	}

	/**
	 * Initializes the theme once. A failed start is not tried again in the same request.
	 *
	 * @throws \Throwable what initTheme() of the theme has thrown
	 */
	public function init(ContainerInterface $container): void
	{
		if ($this->isInitialized) {
			return;
		}

		if ($this->initError !== null) {
			throw $this->initError;
		}

		try {
			$this->bootstrap->initTheme(new ThemeStartEvent($container));
		} catch (\Throwable $th) {
			$this->initError = $th;

			throw $th;
		}

		$this->isInitialized = true;
	}

	/**
	 * Lets the theme prepare the page, once
	 */
	public function initPage(): void
	{
		if ($this->isPageInitialized) {
			return;
		}

		$this->isPageInitialized = true;

		if ($this->bootstrap instanceof InitializesPage) {
			$this->bootstrap->initPage();
		}
	}

	/**
	 * Whether initTheme() of the theme has thrown before
	 */
	public function hasFailed(): bool
	{
		return $this->initError !== null;
	}

	public function isInitialized(): bool
	{
		return $this->isInitialized;
	}

	/**
	 * @return array<string, callable>
	 *
	 * @throws \UnexpectedValueException if a subscribed method can't be called
	 */
	public function getListeners(): array
	{
		$listeners = [];

		foreach ($this->bootstrap->getSubscribedEvents() as $eventName => $method) {
			if (!is_string($eventName) || !is_string($method)) {
				throw new \UnexpectedValueException('getSubscribedEvents() must map event names to method names.');
			}

			$listener = [$this->bootstrap, $method];

			if (!is_callable($listener)) {
				throw new \UnexpectedValueException(sprintf('Listener method "%s" for event "%s" is not callable.', $method, $eventName));
			}

			$listeners[$eventName] = $listener;
		}

		return $listeners;
	}

	public function install(): void
	{
		if ($this->bootstrap instanceof InstallableTheme) {
			$this->bootstrap->install();
		}
	}

	public function uninstall(): void
	{
		if ($this->bootstrap instanceof InstallableTheme) {
			$this->bootstrap->uninstall();
		}
	}

	public function hasSettings(): bool
	{
		return $this->bootstrap instanceof ProvidesThemeSettings;
	}

	public function hasAdminSettings(): bool
	{
		return $this->bootstrap instanceof ProvidesThemeAdminSettings;
	}

	public function getSettingsContent(): string
	{
		return $this->bootstrap instanceof ProvidesThemeSettings ? $this->bootstrap->getSettingsContent() : '';
	}

	public function saveSettings(array $request): void
	{
		if ($this->bootstrap instanceof ProvidesThemeSettings) {
			$this->bootstrap->saveSettings($request);
		}
	}

	public function canSaveAdminSettings(): bool
	{
		return $this->bootstrap instanceof ProvidesThemeAdminSettings;
	}

	public function getAdminSettingsContent(): string
	{
		return $this->bootstrap instanceof ProvidesThemeAdminSettings ? $this->bootstrap->getAdminSettingsContent() : '';
	}

	public function saveAdminSettings(array $request): void
	{
		if ($this->bootstrap instanceof ProvidesThemeAdminSettings) {
			$this->bootstrap->saveAdminSettings($request);
		}
	}

	public function getThemeColor(?int $uid = null): ?string
	{
		return null;
	}

	public function getBackgroundColor(?int $uid = null): ?string
	{
		return null;
	}
}
