<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Addon\AddonBootstrap;
use Friendica\Addon\Event\AddonStartEvent;
use Friendica\Addon\InstallableAddon;
use Friendica\Addon\JobProvider;
use Psr\Container\ContainerInterface;

/**
 * An addon with a bootstrap.php
 *
 * @internal
 */
final class AddonProxy implements Addon
{
	private bool $isInitialized = false;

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
	 * Initializes the addon once
	 */
	public function init(ContainerInterface $container): void
	{
		if ($this->isInitialized) {
			return;
		}

		$this->bootstrap->initAddon(new AddonStartEvent($container));

		$this->isInitialized = true;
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
			$listener = [$this->bootstrap, $method];

			if (!is_callable($listener)) {
				throw new \UnexpectedValueException(sprintf('Listener method "%s" for event "%s" is not callable.', $method, $eventName));
			}

			$listeners[$eventName] = $listener;
		}

		return $listeners;
	}

	/**
	 * @return array<string, callable>
	 *
	 * @throws \UnexpectedValueException if a job method can't be called
	 */
	public function getJobs(): array
	{
		if (!$this->bootstrap instanceof JobProvider) {
			return [];
		}

		$jobs = [];

		foreach ($this->bootstrap->getJobs() as $name => $method) {
			$job = [$this->bootstrap, $method];

			if (!is_callable($job)) {
				throw new \UnexpectedValueException(sprintf('Job method "%s" for job "%s" is not callable.', $method, $name));
			}

			$jobs[$name] = $job;
		}

		return $jobs;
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
}
