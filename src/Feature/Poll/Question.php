<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Poll;

use BadMethodCallException;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Base\Util\DateTimeFormat;

class Question
{
	/**
	 * Update a post question entry
	 *
	 * @param integer $uri_id
	 * @param array   $data
	 * @param bool    $insert_if_missing
	 * @return bool
	 * @throws \Exception
	 */
	public static function update(int $uri_id, array $data = [], bool $insert_if_missing = true)
	{
		if (empty($uri_id)) {
			throw new BadMethodCallException('Empty URI_id');
		}

		$fields = DI::dbaDefinition()->truncateFieldsForTable('post-question', $data);

		// Remove the key fields
		unset($fields['uri-id']);

		if (empty($fields)) {
			return true;
		}

		return DBA::update('post-question', $fields, ['uri-id' => $uri_id], $insert_if_missing ? true : []);
	}

	/**
	 * Delete a post question entry
	 *
	 * @param integer $uri_id
	 * @return bool
	 * @throws \Exception
	 */
	public static function delete(int $uri_id): bool
	{
		return DBA::delete('post-question', ['uri-id' => $uri_id]);
	}

	/**
	 * Check if a post question entry exists for the given URI ID
	 *
	 * @param integer $uri_id
	 * @return boolean exists?
	 */
	public static function exists(int $uri_id): bool
	{
		return DBA::exists('post-question', ['uri-id' => $uri_id]);
	}

	/**
	 * @param integer $uri_id
	 * @param array   $fields Array of selected fields, empty for all
	 * @return array Question record, empty if it doesn't exist
	 * @throws \Exception
	 */
	public static function getByURIId(int $uri_id, array $fields = []): array
	{
		return DBA::selectFirst('post-question', $fields, ['uri-id' => $uri_id]) ?: [];
	}

	/**
	 * Remote questions that local users have got and whose counts should be fetched again: running questions
	 * that haven't been fetched since the given time, and questions that ended within the last day,
	 * but haven't been fetched since then. Questions without end time aren't returned.
	 *
	 * @param string $fetchedBefore Running questions that have been fetched before this time (UTC) are returned
	 * @param int    $limit         Maximum number of questions, the ones that end first are returned first
	 * @return int[] Ids of the item-uri table entries of the questions
	 * @throws \Exception
	 */
	public static function getOutdatedRemoteUriIds(string $fetchedBefore, int $limit = 1000): array
	{
		$now = DateTimeFormat::utcNow();

		$questions = DBA::p(
			"SELECT `uri-id` FROM `post-question`
				WHERE ((`end-time` > ? AND `last-fetched` < ?) OR (`end-time` > ? AND `end-time` <= ? AND `last-fetched` < `end-time`))
				AND EXISTS (SELECT `uri-id` FROM `post-user` WHERE `post-user`.`uri-id` = `post-question`.`uri-id` AND `post-user`.`uid` != ?)
				AND NOT EXISTS (SELECT `uri-id` FROM `post-user` WHERE `post-user`.`uri-id` = `post-question`.`uri-id` AND `post-user`.`origin`)
				ORDER BY `end-time` LIMIT ?",
			$now,
			$fetchedBefore,
			DateTimeFormat::utc('now - 1 day'),
			$now,
			0,
			$limit,
		);

		return array_map(intval(...), array_column(DBA::toArray($questions), 'uri-id'));
	}

	/**
	 * @param integer $id     Question ID
	 * @param array   $fields Array of selected fields, empty for all
	 * @return array|boolean  Question record if it exists, false otherwise
	 */
	public static function getById($id, $fields = [])
	{
		return DBA::selectFirst('post-question', $fields, ['id' => $id]);
	}
}
