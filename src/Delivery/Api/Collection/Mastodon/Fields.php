<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Collection\Mastodon;

use Friendica\Base\BaseCollection;
use Friendica\Delivery\Api\Object\Mastodon\Field;

class Fields extends BaseCollection
{
	/**
	 * @param Field[]  $entities
	 * @param int|null $totalCount
	 */
	public function __construct(array $entities = [], ?int $totalCount = null)
	{
		parent::__construct($entities);

		$this->totalCount = $totalCount ?? count($entities);
	}
}
