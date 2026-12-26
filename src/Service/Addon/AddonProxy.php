<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Contracts\Addon\AddonBootstrap;
use Friendica\Contracts\Addon\InstallableAddon;
use Friendica\Contracts\Addon\JobProvider;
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
		if ($this->initError !== null) {
			throw $this->initError;
		}

		try {
			$this->bootstrap->initAddon(new AddonStartEvent($container));
		} catch (\Throwable $th) {
			$this->initError = $th;

			throw $th;
		}

		$this->isInitialized = true;
	}

	public function isInitialized(): bool
	{
		return $this->isInitialized;
	}

	public function hasFailed(): bool
	{
		return $this->initError !== null;
	}

	/**
	 * @return array<string, callable>
	 *
	 * @throws \UnexpectedValueException if a subscribed method can't be called
	 */
	public function getListeners(): array
	{
		return $this->callables($this->bootstrap->getSubscribedEvents());
	}

	/**
	 * @return array<string, callable>
	 *
	 * @throws \UnexpectedValueException if a job method can't be called
	 */
	public function getJobs(): array
	{
		return $this->bootstrap instanceof JobProvider ? $this->callables($this->bootstrap->getJobs()) : [];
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
		// Not part of the proof of concept
		return false;
	}

	/**
	 * @param array<mixed> $methods name => method of the bootstrap
	 *
	 * @return array<string, callable>
	 */
	private function callables(array $methods): array
	{
		$callables = [];

		foreach ($methods as $name => $method) {
			$callable = [$this->bootstrap, $method];

			if (!is_string($name) || !is_callable($callable)) {
				throw new \UnexpectedValueException('A bootstrap must map names to its methods.');
			}

			$callables[$name] = $callable;
		}

		return $callables;
	}
}
