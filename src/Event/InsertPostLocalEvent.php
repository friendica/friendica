<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * @internal
 */
final class InsertPostLocalEvent extends AbstractEvent implements \Friendica\Contracts\Event\InsertPostLocalEvent
{
	/**
	 * @internal
	 *
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $request
	 */
	public function __construct(
		private array $item,
		private readonly array $request = [],
	) {
		parent::__construct(self::NAME);
	}

	public function getRequestArray(): array
	{
		return $this->request;
	}

	public function getItemArray(): array
	{
		return $this->item;
	}

	public function setItemArray(array $item): void
	{
		$this->item = $item;
	}
}
