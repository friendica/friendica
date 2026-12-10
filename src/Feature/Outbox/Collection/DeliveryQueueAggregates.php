<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Outbox\Collection;

use Friendica\Feature\Outbox\Entity;

final class DeliveryQueueAggregates extends \Friendica\Base\BaseCollection
{
	/**
	 * @param Entity\DeliveryQueueAggregate[] $entities
	 * @param int|null                        $totalCount
	 */
	public function __construct(array $entities = [], ?int $totalCount = null)
	{
		parent::__construct($entities, $totalCount);
	}

	/**
	 * @return Entity\DeliveryQueueAggregate
	 */
	public function current(): Entity\DeliveryQueueAggregate
	{
		return parent::current();
	}
}
