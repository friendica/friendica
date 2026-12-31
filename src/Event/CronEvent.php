<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired by every cron run
 *
 * Listeners must not do any work here, they queue their own worker job for it.
 *
 * @internal
 */
final class CronEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.cron';

	/**
	 * @internal
	 */
	public function __construct()
	{
		parent::__construct(self::NAME);
	}
}
