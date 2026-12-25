<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Queue\Worker;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;

/**
 * Removes orphaned data from deleted users
 */
class RemoveUser
{
	/**
	 * Removes user by id
	 *
	 * @param int $uid User id
	 * @return void
	 */
	public static function execute(int $uid)
	{
		// Only delete if the user is archived
		$condition = ['account_removed' => true, 'uid' => $uid];
		if (!DBA::exists('user', $condition)) {
			return;
		}

		// Now we delete all user items
		$condition = ['uid' => $uid, 'deleted' => false];
		do {
			$items = Post::select(['id'], $condition, ['limit' => 100]);
			while ($item = Post::fetch($items)) {
				Item::markForDeletionById($item['id'], Worker::PRIORITY_NEGLIGIBLE);
			}
			DBA::close($items);
		} while (Post::exists($condition));
	}
}
