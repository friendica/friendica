<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\Contact\Service;

use Friendica\Model\Item;

/**
 * Marks the threads of owner contacts, like groups or video channels, as seen.
 * This is the only place that changes the "unseen" state of these threads.
 */
class OwnerThreadSeen
{
	/**
	 * Marks all posts in the threads of the given owners as seen
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the owners
	 * @throws \Exception
	 */
	public function markSeen(int $uid, array $pcids): void
	{
		if (empty($pcids)) {
			return;
		}

		Item::update(['unseen' => false], array_merge(["`uid` = ? AND `unseen` AND `parent-uri-id` IN (SELECT `uri-id` FROM `post-thread-user` WHERE `uid` = ? AND `owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . '))', $uid, $uid], array_values($pcids)));
	}
}
