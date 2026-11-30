<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Model\Post;

use BadMethodCallException;
use Friendica\Core\L10n;
use Friendica\Core\Worker;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\Post;
use Friendica\Network\HTTPException;
use Friendica\Util\DateTimeFormat;

class QuestionVote
{
	/** Type of the form security token of the vote form in the web view */
	public const FORM_TOKEN = 'item_vote';

	/**
	 * Store the votes of a local user and queue their delivery to the author of the question
	 *
	 * @param integer $uri_id  Id of the item-uri table entry of the question
	 * @param integer $uid     Id of the voting user
	 * @param array   $choices Ids of the selected question options
	 * @param L10n    $l10n    Translates the error messages
	 * @throws HTTPException\NotFoundException            if the question isn't visible to the user
	 * @throws HTTPException\UnprocessableEntityException if the votes aren't valid
	 * @throws \Exception
	 */
	public static function vote(int $uri_id, int $uid, array $choices, L10n $l10n): void
	{
		$question  = Post::selectFirstForUser($uid, ['question-id', 'question-multiple', 'question-end-time'], ['uri-id' => $uri_id, 'uid' => [0, $uid]]);
		$author_id = Contact::getPublicIdByUserId($uid);
		if (empty($question['question-id']) || empty($author_id)) {
			throw new HTTPException\NotFoundException();
		}

		if (!empty($question['question-end-time']) && ($question['question-end-time'] > DBA::NULL_DATETIME) && ($question['question-end-time'] < DateTimeFormat::utcNow())) {
			throw new HTTPException\UnprocessableEntityException($l10n->t('The poll has already ended.'));
		}

		if (array_filter($choices, fn ($choice): bool => filter_var($choice, FILTER_VALIDATE_INT) === false)) {
			throw new HTTPException\UnprocessableEntityException($l10n->t('Invalid choice.'));
		}

		$choices = array_values(array_unique(array_map(intval(...), $choices)));
		if (empty($choices) || (!$question['question-multiple'] && count($choices) > 1)) {
			throw new HTTPException\UnprocessableEntityException($l10n->t('Invalid number of choices.'));
		}

		if (array_diff($choices, array_column(QuestionOption::getByURIId($uri_id), 'id'))) {
			throw new HTTPException\UnprocessableEntityException($l10n->t('Invalid choice.'));
		}

		DBA::transaction();
		try {
			self::lockQuestion($uri_id);

			if (self::hasVoted($uri_id, $author_id)) {
				throw new HTTPException\UnprocessableEntityException($l10n->t('You have already voted on this poll.'));
			}

			foreach ($choices as $choice) {
				if (!self::add($uri_id, $choice, $author_id)) {
					throw new HTTPException\UnprocessableEntityException($l10n->t('You have already voted on this poll.'));
				}
			}

			DBA::commit();
		} catch (\Throwable $e) {
			DBA::rollback();
			throw $e;
		}

		if (Post::exists(['uri-id' => $uri_id, 'origin' => true])) {
			self::updateCounts($uri_id);
			Question::scheduleUpdate($uri_id);
			return;
		}

		// A single job sends the choices one after another, some systems reject votes that arrive in parallel
		Worker::add(Worker::PRIORITY_HIGH, 'SendPollVote', $uid, $uri_id, ...$choices);

		if (!empty($question['question-end-time']) && ($question['question-end-time'] > DBA::NULL_DATETIME)) {
			Worker::add(['priority' => Worker::PRIORITY_MEDIUM, 'delayed' => $question['question-end-time']], 'UpdatePoll', $uri_id, true);
		}
	}

	/**
	 * Store a vote that a contact sent for a local question
	 *
	 * @param integer $uri_id    Id of the item-uri table entry of the question
	 * @param integer $author_id Public contact id (uid=0) of the voter
	 * @param string  $name      Name of the selected question option
	 * @return bool false if the vote isn't valid
	 * @throws \Exception
	 */
	public static function receive(int $uri_id, int $author_id, string $name): bool
	{
		$question = Question::getByURIId($uri_id, ['multiple', 'end-time']);
		if (empty($question)) {
			return false;
		}

		if (($question['end-time'] > DBA::NULL_DATETIME) && ($question['end-time'] < DateTimeFormat::utcNow())) {
			return false;
		}

		$post = Post::selectFirst(['uid'], ['uri-id' => $uri_id, 'origin' => true]);
		if (empty($post) || Contact::isBlocked($author_id) || Contact\User::isBlocked($author_id, $post['uid'])) {
			return false;
		}

		$id = array_search($name, array_column(QuestionOption::getByURIId($uri_id), 'name', 'id'), true);
		if ($id === false) {
			return false;
		}

		DBA::transaction();
		try {
			self::lockQuestion($uri_id);

			if ((!$question['multiple'] && self::hasVoted($uri_id, $author_id)) || !self::add($uri_id, $id, $author_id)) {
				DBA::rollback();
				return false;
			}

			self::updateCounts($uri_id);
			DBA::commit();
		} catch (\Throwable $e) {
			DBA::rollback();
			throw $e;
		}

		Question::scheduleUpdate($uri_id);
		return true;
	}

	/**
	 * Update the vote counts of a local question from the stored votes
	 *
	 * @param integer $uri_id Id of the item-uri table entry of the question
	 * @throws \Exception
	 */
	public static function updateCounts(int $uri_id): void
	{
		$counts = [];
		$votes  = DBA::p("SELECT `id`, COUNT(*) AS `votes` FROM `post-question-vote` WHERE `uri-id` = ? GROUP BY `id`", $uri_id);
		while ($vote = DBA::fetch($votes)) {
			$counts[$vote['id']] = (int) $vote['votes'];
		}
		DBA::close($votes);

		foreach (QuestionOption::getByURIId($uri_id) as $option) {
			QuestionOption::update($uri_id, $option['id'], ['replies' => $counts[$option['id']] ?? 0], false);
		}

		$voters = DBA::fetchFirst("SELECT COUNT(DISTINCT `author-id`) AS `voters` FROM `post-question-vote` WHERE `uri-id` = ?", $uri_id);
		Question::update($uri_id, ['voters' => (int) ($voters['voters'] ?? 0)], false);
	}

	/**
	 * Store a vote for a question option
	 *
	 * @param integer $uri_id    Id of the item-uri table entry of the question
	 * @param integer $id        Id of the question option
	 * @param integer $author_id Public contact id (uid=0) of the voter
	 * @return bool false if the vote already existed
	 * @throws \Exception
	 */
	public static function add(int $uri_id, int $id, int $author_id): bool
	{
		if (empty($uri_id) || empty($author_id)) {
			throw new BadMethodCallException('Empty URI-Id or author-id');
		}

		return DBA::insert('post-question-vote', [
			'uri-id'    => $uri_id,
			'id'        => $id,
			'author-id' => $author_id,
			'created'   => DateTimeFormat::utcNow(),
		], Database::INSERT_IGNORE);
	}

	/**
	 * Remove a vote for a question option
	 *
	 * @param integer $uri_id    Id of the item-uri table entry of the question
	 * @param integer $id        Id of the question option
	 * @param integer $author_id Public contact id (uid=0) of the voter
	 * @return bool
	 * @throws \Exception
	 */
	public static function delete(int $uri_id, int $id, int $author_id): bool
	{
		return DBA::delete('post-question-vote', ['uri-id' => $uri_id, 'id' => $id, 'author-id' => $author_id]);
	}

	/**
	 * Remove all votes of a question
	 *
	 * @param integer $uri_id Id of the item-uri table entry of the question
	 * @return bool
	 * @throws \Exception
	 */
	public static function deleteByURIId(int $uri_id): bool
	{
		return DBA::delete('post-question-vote', ['uri-id' => $uri_id]);
	}

	/**
	 * Check if the given contact voted for the question option
	 *
	 * @param integer $uri_id    Id of the item-uri table entry of the question
	 * @param integer $id        Id of the question option
	 * @param integer $author_id Public contact id (uid=0) of the voter
	 * @return bool
	 * @throws \Exception
	 */
	public static function exists(int $uri_id, int $id, int $author_id): bool
	{
		return DBA::exists('post-question-vote', ['uri-id' => $uri_id, 'id' => $id, 'author-id' => $author_id]);
	}

	/**
	 * Fetch the ids of the question options the given contact voted for
	 *
	 * @param integer $uri_id    Id of the item-uri table entry of the question
	 * @param integer $author_id Public contact id (uid=0) of the voter
	 * @return int[]
	 * @throws \Exception
	 */
	public static function getChoices(int $uri_id, int $author_id): array
	{
		$votes = DBA::selectToArray('post-question-vote', ['id'], ['uri-id' => $uri_id, 'author-id' => $author_id], ['order' => ['id']]);
		return array_map(intval(...), array_column($votes, 'id'));
	}

	/**
	 * Fetch the public contact ids of all voters of the question
	 *
	 * @param integer $uri_id Id of the item-uri table entry of the question
	 * @return int[]
	 * @throws \Exception
	 */
	public static function getVoters(int $uri_id): array
	{
		$voters = DBA::selectToArray('post-question-vote', ['author-id'], ['uri-id' => $uri_id], ['group_by' => ['author-id']]);
		return array_map(intval(...), array_column($voters, 'author-id'));
	}

	/**
	 * Lock the question row until the end of the current transaction
	 *
	 * This serialises parallel votes on the question, so a second request only checks for existing votes after the first one committed.
	 *
	 * @param integer $uri_id Id of the item-uri table entry of the question
	 * @throws \Exception
	 */
	private static function lockQuestion(int $uri_id): void
	{
		DBA::close(DBA::p("SELECT `uri-id` FROM `post-question` WHERE `uri-id` = ? FOR UPDATE", $uri_id));
	}

	/**
	 * Check if the given contact voted on the question
	 *
	 * @param integer $uri_id    Id of the item-uri table entry of the question
	 * @param integer $author_id Public contact id (uid=0) of the voter
	 * @return bool
	 * @throws \Exception
	 */
	public static function hasVoted(int $uri_id, int $author_id): bool
	{
		if (empty($uri_id) || empty($author_id)) {
			throw new BadMethodCallException('Empty URI-Id or author-id');
		}

		return DBA::exists('post-question-vote', ['uri-id' => $uri_id, 'author-id' => $author_id]);
	}
}
