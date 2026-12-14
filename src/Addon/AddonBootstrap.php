<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Addon;

use Friendica\Addon\Event\AddonStartEvent;

/**
 * Entry point of an addon, returned by its bootstrap.php
 *
 * @internal Proof of concept, no BC promise yet
 */
interface AddonBootstrap
{
	/**
	 * Returns the class names of the services the addon needs.
	 *
	 * @return class-string[]
	 */
	public function getRequiredDependencies(): array;

	/**
	 * Returns the events the addon listens to.
	 *
	 * @return array<string, string> event name => method of this object
	 */
	public function getSubscribedEvents(): array;

	/**
	 * Called once before any listener, with the requested services.
	 */
	public function initAddon(AddonStartEvent $event): void;
}
