<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util;

use Friendica\Base\Event\EventDispatcher;
use Friendica\DI;

/**
 * Registers listeners at the event dispatcher of the DI container
 */
trait ListensToEventsTrait
{
	/**
	 * @param string   $eventName Name of the event, e.g. `AddonSettingsPostEvent::NAME`
	 * @param callable $listener  Gets the event, can change it
	 */
	private function listenTo(string $eventName, callable $listener): void
	{
		$eventDispatcher = DI::eventDispatcher();

		if (!$eventDispatcher instanceof EventDispatcher) {
			$this->fail('The event dispatcher of the container is expected to be a ' . EventDispatcher::class);
		}

		$eventDispatcher->addListener($eventName, $listener);
	}
}
