<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Collection\Mastodon;

use Friendica\Base\BaseCollection;
use Friendica\Delivery\Api\Object\Mastodon\Mention;

class Mentions extends BaseCollection
{
	/**
	 * @return Mention
	 */
	public function current(): Mention
	{
		return parent::current();
	}
}
