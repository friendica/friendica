<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Event;

use Friendica\Core\Event\AbstractEvent;

/**
 * Fired after the ACL autocomplete lookup results are collected.
 *
 * Can be used by addons to add, change or remove the lookup results.
 *
 * @internal
 */
final class AclLookupEndEvent extends AbstractEvent
{
	public const NAME = 'friendica.data.acl_lookup_end';

	/**
	 * @internal
	 *
	 * @param int|string $start Raw request value, kept as it was received to not change the JSON response
	 * @param int|string $count Raw request value, kept as it was received to not change the JSON response
	 */
	public function __construct(
		private int $total,
		private int|string $start,
		private int|string $count,
		private readonly array $circles,
		private readonly array $contacts,
		private array $items,
		private readonly string $type,
		private readonly string $search,
	) {
		parent::__construct(self::NAME);
	}

	public function getTotal(): int
	{
		return $this->total;
	}

	public function getStart(): int|string
	{
		return $this->start;
	}

	public function getCount(): int|string
	{
		return $this->count;
	}

	public function getCircles(): array
	{
		return $this->circles;
	}

	public function getContacts(): array
	{
		return $this->contacts;
	}

	public function getItems(): array
	{
		return $this->items;
	}

	public function getType(): string
	{
		return $this->type;
	}

	public function getSearch(): string
	{
		return $this->search;
	}

	public function setTotal(int $total): void
	{
		$this->total = $total;
	}

	public function setStart(int|string $start): void
	{
		$this->start = $start;
	}

	public function setCount(int|string $count): void
	{
		$this->count = $count;
	}

	public function setItems(array $items): void
	{
		$this->items = $items;
	}
}
