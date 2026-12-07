<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Post;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Database\DBA;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Model\Post;
use Friendica\Model\Post\Question;
use Friendica\Model\Post\QuestionOption;
use Friendica\Post\Exception\InvalidPollException;
use Friendica\Post\Repository\PollVote;
use Friendica\Util\DateTimeFormat;
use Psr\Log\LoggerInterface;

/**
 * Creating and editing polls: the polls of local posts and the changes that remote systems send for their polls
 */
class PollEditing
{
	public function __construct(
		private readonly PollVote $pollVotes,
		private readonly PollScheduler $scheduler,
		private readonly IManageConfigValues $config,
		private readonly L10n $l10n,
		private readonly DbaDefinition $dbaDefinition,
		private readonly LoggerInterface $logger,
	) {}

	/**
	 * Validate the poll of a local post against the limits of the instance
	 *
	 * @param array $options    Option names
	 * @param int   $expiresIn  Duration in seconds
	 * @param bool  $multiple   true if more than one option can be selected
	 * @param bool  $hideTotals true if the counts are hidden until the poll ends
	 * @return array{options: string[], expires-in: int, multiple: bool, hide-totals: bool} Poll data for create() and edit()
	 * @throws InvalidPollException
	 */
	public function validate(array $options, int $expiresIn, bool $multiple, bool $hideTotals): array
	{
		$maxOptions = (int) $this->config->get('poll', 'max_options');
		$maxChars   = (int) $this->config->get('poll', 'max_characters_per_option');
		$minExpires = (int) $this->config->get('poll', 'min_expiration');
		$maxExpires = (int) $this->config->get('poll', 'max_expiration');

		$options = array_values(array_map(fn ($option): string => trim((string) $option), $options));

		if ((count($options) < 2) || (count($options) > $maxOptions)) {
			throw new InvalidPollException($this->l10n->t('A poll needs between %d and %d options.', 2, $maxOptions));
		}

		foreach ($options as $option) {
			if ($option === '') {
				throw new InvalidPollException($this->l10n->t('Poll options must not be empty.'));
			}
			if (mb_strlen($option) > $maxChars) {
				throw new InvalidPollException($this->l10n->t('Poll options must not be longer than %d characters.', $maxChars));
			}
		}

		if (count(array_unique($options)) !== count($options)) {
			throw new InvalidPollException($this->l10n->t('Poll options must be unique.'));
		}

		if (($expiresIn < $minExpires) || ($expiresIn > $maxExpires)) {
			throw new InvalidPollException($this->l10n->t('The poll duration must be between %d and %d seconds.', $minExpires, $maxExpires));
		}

		return ['options' => $options, 'expires-in' => $expiresIn, 'multiple' => $multiple, 'hide-totals' => $hideTotals];
	}

	/**
	 * Store the poll of a new local post
	 *
	 * @param int   $uriId    Id of the item-uri table entry of the post
	 * @param array $question Poll data from validate()
	 * @throws \Exception
	 */
	public function create(int $uriId, array $question): void
	{
		$this->scheduler->scheduleClosing($uriId, $this->store($uriId, $question));
	}

	/**
	 * Change the poll of an edited local post. Changed options or a changed choice type reset the votes
	 * and restart the poll, other edits keep the votes and the end time.
	 *
	 * @param int   $uriId    Id of the item-uri table entry of the post
	 * @param array $question Poll data from validate()
	 * @return bool true if the poll has been restarted
	 * @throws \Exception
	 */
	public function edit(int $uriId, array $question): bool
	{
		if (!Question::getByURIId($uriId, ['id'])) {
			$this->create($uriId, $question);
			return true;
		}

		if (!$this->isModified($uriId, $question['multiple'], $question['options'])) {
			Question::update($uriId, ['hide-totals' => $question['hide-totals']], false);
			return false;
		}

		$this->pollVotes->deleteByUriId($uriId);
		QuestionOption::deleteFrom($uriId, 0);
		$this->create($uriId, $question);
		return true;
	}

	/**
	 * Remove the poll of a post, its votes and its options
	 *
	 * @param int $uriId Id of the item-uri table entry of the post
	 * @return bool false if the post had no poll
	 * @throws \Exception
	 */
	public function remove(int $uriId): bool
	{
		if (!Question::getByURIId($uriId, ['id'])) {
			return false;
		}

		$this->pollVotes->deleteByUriId($uriId);
		QuestionOption::deleteFrom($uriId, 0);
		Question::delete($uriId);
		return true;
	}

	/**
	 * Store the poll of a remote post
	 *
	 * Changed options or a changed choice type reset the votes, the remote system resets them as well.
	 * When the end time changes, the local voters are notified after the new end time.
	 *
	 * @param int        $uriId    Id of the item-uri table entry of the post
	 * @param bool       $multiple true if more than one option can be selected
	 * @param int|null   $voters   Number of voters, null if the remote system doesn't send it
	 * @param string|null $endTime End time in UTC, null if the poll doesn't end
	 * @param array<int, array{name: string, replies: int}> $options
	 * @throws \Exception
	 */
	public function receive(int $uriId, bool $multiple, ?int $voters, ?string $endTime, array $options): void
	{
		$stored = Question::getByURIId($uriId, ['end-time']);

		// An ended poll keeps its end time, "closed: true" without a date would move it on every fetch
		if (($endTime !== null) && !empty($stored) && ($stored['end-time'] > DBA::NULL_DATETIME) && ($stored['end-time'] <= DateTimeFormat::utcNow()) && ($endTime <= DateTimeFormat::utcNow())) {
			$endTime = $stored['end-time'];
		}

		$names = array_column($options, 'name');
		if ($this->isModified($uriId, $multiple, $names)) {
			$this->logger->info('Poll has been modified, votes are reset', ['uri-id' => $uriId]);
			$this->pollVotes->deleteByUriId($uriId);
			QuestionOption::deleteFrom($uriId, count($names));
		}

		$question = ['multiple' => $multiple, 'last-fetched' => DateTimeFormat::utcNow()];

		// A count of 0 is stored as well, since the remote system resets it when the poll is modified
		if ($voters !== null) {
			$question['voters'] = $voters;
		}

		if ($endTime !== null) {
			$question['end-time'] = $endTime;
		}

		Question::update($uriId, $question);

		foreach ($options as $id => $option) {
			QuestionOption::update($uriId, $id, ['name' => $option['name'], 'replies' => $option['replies']]);
		}

		if (!empty($stored) && ($endTime !== null) && ($stored['end-time'] !== $endTime) && $this->pollVotes->hasVotes($uriId)) {
			$this->scheduler->scheduleFinalCheck($uriId, $endTime);
		}
	}

	/**
	 * Check if the counts of a remote poll should be fetched again. Like on Mastodon, a poll is fetched at most once a minute
	 * and not anymore after it has been fetched after its end. Ended polls are only fetched on the day they ended.
	 *
	 * @param int $uriId Id of the item-uri table entry of the post
	 * @throws \Exception
	 */
	public function isOutdated(int $uriId): bool
	{
		$question = Question::getByURIId($uriId, ['end-time', 'last-fetched']);
		if (empty($question) || Post::exists(['uri-id' => $uriId, 'origin' => true])) {
			return false;
		}

		$lastFetched = (string) ($question['last-fetched'] ?? DBA::NULL_DATETIME);
		if ($lastFetched > DateTimeFormat::utc('now - 1 minute')) {
			return false;
		}

		$endTime = (string) ($question['end-time'] ?? DBA::NULL_DATETIME);
		if ($endTime <= DBA::NULL_DATETIME) {
			return true;
		}

		if ($endTime > DateTimeFormat::utcNow()) {
			return true;
		}

		return ($lastFetched < $endTime) && ($endTime > DateTimeFormat::utc('now - 1 day'));
	}

	/**
	 * Fetch the current counts of a remote poll in the background when they are outdated
	 *
	 * @param int $uriId Id of the item-uri table entry of the post
	 * @throws \Exception
	 */
	public function refreshIfOutdated(int $uriId): void
	{
		if ($this->isOutdated($uriId)) {
			$this->scheduler->scheduleRefresh($uriId);
		}
	}

	/**
	 * @return string End time of the poll
	 * @throws \Exception
	 */
	private function store(int $uriId, array $question): string
	{
		$endTime = DateTimeFormat::utc('now + ' . (int) $question['expires-in'] . ' seconds');

		Question::update($uriId, [
			'multiple'    => $question['multiple'],
			'hide-totals' => $question['hide-totals'],
			'voters'      => 0,
			'end-time'    => $endTime,
		]);

		foreach ($question['options'] as $id => $name) {
			QuestionOption::update($uriId, $id, ['name' => $name, 'replies' => 0]);
		}

		return $endTime;
	}

	/**
	 * Check if the choice type or the options of a stored poll differ from the given ones
	 *
	 * @param string[] $names Option names in their order
	 * @return bool false if the poll isn't stored yet
	 * @throws \Exception
	 */
	private function isModified(int $uriId, bool $multiple, array $names): bool
	{
		$question = Question::getByURIId($uriId, ['multiple']);
		if (empty($question)) {
			return false;
		}

		if ((bool) $question['multiple'] !== $multiple) {
			return true;
		}

		$names = array_map(fn ($name) => $this->dbaDefinition->truncateFieldsForTable('post-question-option', ['name' => $name])['name'] ?? null, array_values($names));

		return array_column(QuestionOption::getByURIId($uriId), 'name') !== $names;
	}
}
