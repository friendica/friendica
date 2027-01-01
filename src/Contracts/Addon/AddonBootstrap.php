<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Addon;

use Friendica\Contracts\Event\AddonStartEvent;

/**
 * Entry point of an addon, returned by its bootstrap.php. The constructor must not do any work.
 *
 * @internal No BC promise until the official addons have proven it
 */
interface AddonBootstrap
{
	/**
	 * @return class-string[] the services of Friendica\Contracts\Service and the released PSR interfaces the addon needs
	 */
	public function getRequiredDependencies(): array;

	/**
	 * @return array<string, string> event name => method of this object
	 */
	public function getSubscribedEvents(): array;

	/**
	 * Called once when the addon is needed, before its first listener, installation or uninstallation
	 */
	public function initAddon(AddonStartEvent $event): void;
}
