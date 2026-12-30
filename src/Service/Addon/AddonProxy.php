<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Contracts\Addon\AddonBootstrap;
use Friendica\Contracts\Addon\InstallableAddon;
use Friendica\Event\AddonStartEvent;
use Psr\Container\ContainerInterface;

/**
 * An addon with a bootstrap.php
 *
 * @internal
 */
final class AddonProxy implements ManagedAddon
{
	private bool $isInitialized = false;

	private bool $isStarting = false;

	private ?\Throwable $initError = null;

	public function __construct(private readonly AddonBootstrap $bootstrap) {}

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
	 * Initializes the addon once. A failed start is not tried again in the same request.
	 *
	 * @throws \Throwable what initAddon() of the addon has thrown
	 */
	public function init(ContainerInterface $container): void
	{
		if ($this->isInitialized) {
			return;
		}

		if ($this->initError !== null) {
			throw $this->initError;
		}

		$this->isStarting = true;

		try {
			$this->bootstrap->initAddon(new AddonStartEvent($container));
		} catch (\Throwable $th) {
			$this->initError = $th;

			throw $th;
		} finally {
			$this->isStarting = false;
		}

		$this->isInitialized = true;
	}

	/** True while initAddon() runs, the addon can't handle events yet */
	public function isStarting(): bool
	{
		return $this->isStarting;
	}

	public function hasFailed(): bool
	{
		return $this->initError !== null;
	}

	/**
	 * @return array<string, callable> event name => listener
	 *
	 * @throws \UnexpectedValueException if a subscribed method can't be called
	 */
	public function getListeners(): array
	{
		$listeners = [];

		foreach ($this->bootstrap->getSubscribedEvents() as $eventName => $method) {
			$listener = [$this->bootstrap, $method];

			if (!is_string($eventName) || !is_callable($listener)) {
				throw new \UnexpectedValueException('A bootstrap must map event names to its methods.');
			}

			$listeners[$eventName] = $listener;
		}

		return $listeners;
	}

	public function install(): void
	{
		if ($this->bootstrap instanceof InstallableAddon) {
			$this->bootstrap->install();
		}
	}

	public function uninstall(): void
	{
		if ($this->bootstrap instanceof InstallableAddon) {
			$this->bootstrap->uninstall();
		}
	}

	public function hasAdminSettings(): bool
	{
		// Addons with a bootstrap.php have no admin page yet
		return false;
	}
}
