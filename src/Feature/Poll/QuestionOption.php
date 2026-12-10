<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Poll;

use BadMethodCallException;
use Friendica\Base\Database\DBA;
use Friendica\DI;

class QuestionOption
{
	/**
	 * Update a post question-option entry
	 *
	 * @param integer $uri_id
	 * @param integer $id
	 * @param array   $data
	 * @param bool    $insert_if_missing
	 * @return bool
	 * @throws \Exception
	 */
	public static function update(int $uri_id, int $id, array $data = [], bool $insert_if_missing = true)
	{
		if (empty($uri_id)) {
			throw new BadMethodCallException('Empty URI_id');
		}

		$fields = DI::dbaDefinition()->truncateFieldsForTable('post-question-option', $data);

		// Remove the key fields
		unset($fields['uri-id']);
		unset($fields['id']);

		if (empty($fields)) {
			return true;
		}

		return DBA::update('post-question-option', $fields, ['uri-id' => $uri_id, 'id' => $id], $insert_if_missing ? true : []);
	}

	/**
	 * Delete the options of a question from the given position on
	 *
	 * @param integer $uri_id
	 * @param integer $id     First option id to delete
	 * @return bool
	 * @throws \Exception
	 */
	public static function deleteFrom(int $uri_id, int $id): bool
	{
		return DBA::delete('post-question-option', ["`uri-id` = ? AND `id` >= ?", $uri_id, $id]);
	}

	/**
	 * Retrieves the question options associated with the provided item ID.
	 *
	 * @param int $uri_id
	 * @return array
	 * @throws \Exception
	 */
	public static function getByURIId(int $uri_id)
	{
		$condition = ['uri-id' => $uri_id];

		return DBA::selectToArray('post-question-option', [], $condition, ['order' => ['id']]);
	}

	/**
	 * Retrieves a single question option by its primary key.
	 *
	 * @param int $uri_id
	 * @param int $id
	 * @return array Question option record, empty if it doesn't exist
	 * @throws \Exception
	 */
	public static function getOption(int $uri_id, int $id): array
	{
		return DBA::selectFirst('post-question-option', [], ['uri-id' => $uri_id, 'id' => $id]) ?: [];
	}
}
