<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Database\DBA;

class RemoveUnusedTags
{
	/**
	 * Delete tag entries that aren't used anymore
	 */
	public static function execute()
	{
		$condition = ["NOT `id` IN (SELECT `tid` FROM `post-category` WHERE `tid` = `tag`.`id`) AND NOT `id` IN (SELECT `tid` FROM `post-tag` WHERE `tid` = `tag`.`id`)"];

		// A single delete would lock the whole table for a long time, which blocks the storing of new tags.
		// So the unused tags are collected without locking and deleted in small chunks.
		$tags = DBA::select('tag', ['id'], $condition);
		while ($rows = DBA::toArray($tags, false, 100)) {
			DBA::delete('tag', DBA::mergeConditions(['id' => array_column($rows, 'id')], $condition));
		}
		DBA::close($tags);
	}
}
