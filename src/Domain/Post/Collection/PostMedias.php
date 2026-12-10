<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Post\Collection;

use Friendica\Base\BaseCollection;
use Friendica\Domain\Post\Entity;

class PostMedias extends BaseCollection
{
	/**
	 * @param Entity\PostMedia[] $entities
	 * @param int|null                   $totalCount
	 */
	public function __construct(array $entities = [], ?int $totalCount = null)
	{
		parent::__construct($entities, $totalCount);
	}

	/**
	 * @return Entity\PostMedia
	 */
	public function current(): Entity\PostMedia
	{
		return parent::current();
	}

	/**
	 * Determine whether all the collection's item have at least one set of dimensions provided
	 *
	 * @return bool
	 */
	public function haveDimensions(): bool
	{
		return array_reduce($this->getArrayCopy(), fn (bool $carry, Entity\PostMedia $item): bool => $carry && $item->hasDimensions(), true);
	}
}
