<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * @internal
 */
final class NotifierNormalEvent extends AbstractEvent implements \Friendica\Contracts\Event\NotifierNormalEvent
{
	/**
	 * @internal
	 *
	 * @param array<string, mixed> $item
	 * @param int                  $priority Worker priority of the running notifier
	 */
	public function __construct(
		private readonly array $item,
		private readonly int $priority,
	) {
		parent::__construct(self::NAME);
	}

	public function getItemArray(): array
	{
		return $this->item;
	}

	public function getPriority(): int
	{
		return $this->priority;
	}
}
