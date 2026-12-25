<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Domain\Contact\Relation;

/**
 * Update contact suggestions for all active users
 */
class UpdateAllSuggestions
{
	public static function execute()
	{
		$users = DBA::select('user', ['uid'], ["`last-activity` > ? AND `uid` > ?", DateTimeFormat::utc('now - 3 days', 'Y-m-d'), 0]);
		while ($user = DBA::fetch($users)) {
			Relation::updateCachedSuggestions($user['uid'], true);
		}
		DBA::close($users);
	}
}
