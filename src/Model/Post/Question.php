<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Model\Post;

use BadMethodCallException;
use Friendica\Core\Worker;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Network\HTTPException;
use Friendica\Util\DateTimeFormat;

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
	 * Check if the choice type or the options of a stored question differ from the given ones
	 *
	 * @param integer $uri_id
	 * @param bool    $multiple
	 * @param array   $names    Option names in their order
	 * @return bool false if the question isn't stored yet
	 * @throws \Exception
	 */
	public static function isModified(int $uri_id, bool $multiple, array $names): bool
	{
		$question = DBA::selectFirst('post-question', ['multiple'], ['uri-id' => $uri_id]);
		if (empty($question)) {
			return false;
		}

		if ((bool) $question['multiple'] !== $multiple) {
			return true;
		}

		$names = array_map(function ($name) {
			return DI::dbaDefinition()->truncateFieldsForTable('post-question-option', ['name' => $name])['name'] ?? null;
		}, array_values($names));

		return array_column(QuestionOption::getByURIId($uri_id), 'name') !== $names;
	}

	/**
	 * Validate the question of a new post
	 *
	 * @param array   $options     Option names
	 * @param integer $expires_in  Duration in seconds
	 * @param bool    $multiple
	 * @param bool    $hide_totals
	 * @return array Question data for Item::insert
	 * @throws HTTPException\UnprocessableEntityException
	 */
	public static function validate(array $options, int $expires_in, bool $multiple, bool $hide_totals): array
	{
		$config      = DI::config();
		$max_options = (int) $config->get('poll', 'max_options');
		$max_chars   = (int) $config->get('poll', 'max_characters_per_option');
		$min_expires = (int) $config->get('poll', 'min_expiration');
		$max_expires = (int) $config->get('poll', 'max_expiration');

		$options = array_values(array_map(fn ($option): string => trim((string) $option), $options));

		if ((count($options) < 2) || (count($options) > $max_options)) {
			throw new HTTPException\UnprocessableEntityException(DI::l10n()->t('A poll needs between %d and %d options.', 2, $max_options));
		}

		foreach ($options as $option) {
			if ($option === '') {
				throw new HTTPException\UnprocessableEntityException(DI::l10n()->t('Poll options must not be empty.'));
			}
			if (mb_strlen($option) > $max_chars) {
				throw new HTTPException\UnprocessableEntityException(DI::l10n()->t('Poll options must not be longer than %d characters.', $max_chars));
			}
		}

		if (count(array_unique($options)) != count($options)) {
			throw new HTTPException\UnprocessableEntityException(DI::l10n()->t('Poll options must be unique.'));
		}

		if (($expires_in < $min_expires) || ($expires_in > $max_expires)) {
			throw new HTTPException\UnprocessableEntityException(DI::l10n()->t('The poll duration must be between %d and %d seconds.', $min_expires, $max_expires));
		}

		return ['options' => $options, 'expires-in' => $expires_in, 'multiple' => $multiple, 'hide-totals' => $hide_totals];
	}

	/**
	 * Store the question of a new local post
	 *
	 * @param integer $uri_id
	 * @param array   $question Question data from validate()
	 * @throws \Exception
	 */
	public static function insert(int $uri_id, array $question): void
	{
		self::store($uri_id, $question);
		self::scheduleClosing($uri_id);
	}

	/**
	 * Change the question of an edited local post. Changed options or a changed choice type reset the votes
	 * and restart the question, other edits keep the votes and the end time.
	 *
	 * @param integer $uri_id
	 * @param array   $question Question data from validate()
	 * @return bool true if the question has been restarted
	 * @throws \Exception
	 */
	public static function edit(int $uri_id, array $question): bool
	{
		if (!self::getByURIId($uri_id, ['id'])) {
			self::insert($uri_id, $question);
			return true;
		}

		if (!self::isModified($uri_id, $question['multiple'], $question['options'])) {
			self::update($uri_id, ['hide-totals' => $question['hide-totals']], false);
			return false;
		}

		QuestionVote::deleteByURIId($uri_id);
		QuestionOption::deleteFrom($uri_id, 0);
		self::store($uri_id, $question);
		self::scheduleClosing($uri_id);
		return true;
	}

	/**
	 * @param integer $uri_id
	 * @param array   $question Question data from validate()
	 * @throws \Exception
	 */
	private static function store(int $uri_id, array $question): void
	{
		self::update($uri_id, [
			'multiple'    => $question['multiple'],
			'hide-totals' => $question['hide-totals'],
			'voters'      => 0,
			'end-time'    => DateTimeFormat::utc('now + ' . (int) $question['expires-in'] . ' seconds'),
		]);

		foreach ($question['options'] as $id => $name) {
			QuestionOption::update($uri_id, $id, ['name' => $name, 'replies' => 0]);
		}
	}

	/**
	 * Schedule the closing of a local question at its end time. A pending closing is moved, since
	 * Worker::add doesn't add a job that is already queued.
	 *
	 * @param integer $uri_id
	 * @throws \Exception
	 */
	private static function scheduleClosing(int $uri_id): void
	{
		$end_time  = self::getByURIId($uri_id, ['end-time'])['end-time'];
		$condition = ['command' => 'UpdatePoll', 'parameter' => json_encode([$uri_id, true]), 'done' => false, 'pid' => 0];

		if (DBA::exists('workerqueue', $condition)) {
			DBA::update('workerqueue', ['next_try' => $end_time], $condition);
		} else {
			Worker::add(['priority' => Worker::PRIORITY_MEDIUM, 'delayed' => $end_time], 'UpdatePoll', $uri_id, true);
		}
	}

	/**
	 * Transmit the vote counts of a local question. Further calls within a minute are combined.
	 *
	 * @param integer $uri_id
	 * @throws \Exception
	 */
	public static function scheduleUpdate(int $uri_id): void
	{
		Worker::add(['priority' => Worker::PRIORITY_MEDIUM, 'delayed' => DateTimeFormat::utc('now + 1 minute')], 'UpdatePoll', $uri_id);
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
	 * @param integer $id     Question ID
	 * @param array   $fields Array of selected fields, empty for all
	 * @return array|boolean  Question record if it exists, false otherwise
	 */
	public static function getById($id, $fields = [])
	{
		return DBA::selectFirst('post-question', $fields, ['id' => $id]);
	}
}
