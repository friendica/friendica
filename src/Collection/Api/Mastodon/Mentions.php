<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Collection\Api\Mastodon;

use Friendica\BaseCollection;
use Friendica\Object\Api\Mastodon\Mention;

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
