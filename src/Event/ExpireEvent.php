<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired by the daily expiry run
 *
 * Listeners must not do any work here, they queue their own worker job for it.
 *
 * @internal
 */
final class ExpireEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.expire';

	/**
	 * @internal
	 *
	 * @param int    $priority Worker priority of the running expiry
	 * @param string $created  Creation date of the running worker job
	 */
	public function __construct(
		private readonly int $priority,
		private readonly string $created,
	) {
		parent::__construct(self::NAME);
	}

	public function getPriority(): int
	{
		return $this->priority;
	}

	public function getCreated(): string
	{
		return $this->created;
	}
}
