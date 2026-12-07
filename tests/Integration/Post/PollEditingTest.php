<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Post;

use Friendica\Database\DBA;
use Friendica\Model\Post\Question;
use Friendica\Model\Post\QuestionOption;
use Friendica\Post\Exception\InvalidPollException;
use Friendica\Post\PollEditing;
use Friendica\Post\Repository\PollVote;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;

final class PollEditingTest extends FixtureTestCase
{
	private PollEditing $editing;
	private PollVote $votes;

	protected function setUp(): void
	{
		parent::setUp();

		$this->editing = $this->dice->create(PollEditing::class);
		$this->votes   = $this->dice->create(PollVote::class);
	}

	private function createUriId(): int
	{
		DBA::insert('item-uri', ['uri' => 'https://mastodon.example/statuses/' . uniqid()]);
		return DBA::lastInsertId();
	}

	private function createPublicContact(): int
	{
		$url = 'https://friendica.local/profile/' . uniqid();
		DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => $url]);
		return DBA::lastInsertId();
	}

	/**
	 * Store a poll like it arrives from a remote system
	 */
	private function receive(int $uriId, array $names, bool $multiple = false, int $replies = 0, ?int $voters = null, ?string $endTime = null): void
	{
		$options = array_map(fn (string $name): array => ['name' => $name, 'replies' => $replies], $names);
		$this->editing->receive($uriId, $multiple, $voters, $endTime, $options);
	}

	private function optionNames(int $uriId): array
	{
		return array_column(QuestionOption::getByURIId($uriId), 'name');
	}

	private function storedVoters(int $uriId): ?int
	{
		$voters = Question::getByURIId($uriId, ['voters'])['voters'] ?? null;
		return isset($voters) ? (int) $voters : null;
	}

	/**
	 * @return array{next_try: string}[]
	 */
	private function closingJobs(int $uriId, string $endTime): array
	{
		return DBA::selectToArray('workerqueue', ['next_try'], ['command' => 'UpdatePoll', 'parameter' => json_encode([$uriId, $endTime]), 'done' => false]);
	}

	public function testValidateReturnsThePollData(): void
	{
		self::assertSame(
			['options' => ['Yes', 'No'], 'expires-in' => 3600, 'multiple' => true, 'hide-totals' => false],
			$this->editing->validate([' Yes ', 'No'], 3600, true, false),
		);
	}

	public static function dataInvalidPolls(): array
	{
		return [
			'one option'        => [['Yes'], 3600],
			'too many options'  => [['A', 'B', 'C', 'D', 'E'], 3600],
			'empty option'      => [['Yes', ' '], 3600],
			'too long option'   => [['Yes', str_repeat('x', 51)], 3600],
			'duplicate options' => [['Yes', 'Yes'], 3600],
			'too short'         => [['Yes', 'No'], 299],
			'too long'          => [['Yes', 'No'], 2629747],
		];
	}

	#[DataProvider('dataInvalidPolls')]
	public function testValidateRejectsInvalidPolls(array $options, int $expiresIn): void
	{
		$this->expectException(InvalidPollException::class);
		$this->editing->validate($options, $expiresIn, false, false);
	}

	public function testCreateStoresThePollAndSchedulesTheClosing(): void
	{
		$uriId = $this->createUriId();

		$this->editing->create($uriId, $this->editing->validate(['Yes', 'No'], 3600, false, true));

		$question = Question::getByURIId($uriId);
		self::assertSame(0, (int) $question['voters']);
		self::assertSame(1, (int) $question['hide-totals']);
		self::assertEqualsWithDelta(time() + 3600, strtotime($question['end-time'] . ' UTC'), 60);
		self::assertSame(['Yes', 'No'], $this->optionNames($uriId));

		$jobs = $this->closingJobs($uriId, $question['end-time']);
		self::assertCount(1, $jobs);
		self::assertSame($question['end-time'], $jobs[0]['next_try']);
	}

	public function testEditWithoutChangesKeepsVotesAndEndTime(): void
	{
		$uriId = $this->createUriId();
		$this->editing->create($uriId, $this->editing->validate(['Yes', 'No'], 3600, false, false));
		Question::update($uriId, ['end-time' => '2030-01-01 00:00:00']);
		$this->votes->insert($uriId, 0, $this->createPublicContact());

		self::assertFalse($this->editing->edit($uriId, $this->editing->validate(['Yes', 'No'], 86400, false, true)));

		$question = Question::getByURIId($uriId);
		self::assertSame('2030-01-01 00:00:00', $question['end-time']);
		self::assertSame(1, (int) $question['hide-totals']);
		self::assertSame(1, DBA::count('post-question-vote', ['uri-id' => $uriId]));
	}

	public function testEditWithChangedOptionsRestartsThePoll(): void
	{
		$uriId = $this->createUriId();
		$this->editing->create($uriId, $this->editing->validate(['Yes', 'No', 'Maybe'], 3600, false, false));
		$this->votes->insert($uriId, 0, $this->createPublicContact());

		self::assertTrue($this->editing->edit($uriId, $this->editing->validate(['Yes', 'No'], 86400, false, false)));

		$question = Question::getByURIId($uriId);
		self::assertEqualsWithDelta(time() + 86400, strtotime($question['end-time'] . ' UTC'), 60);
		self::assertSame(['Yes', 'No'], $this->optionNames($uriId));
		self::assertFalse($this->votes->hasVotes($uriId));
		self::assertCount(1, $this->closingJobs($uriId, $question['end-time']));
	}

	public function testEditWithChangedChoiceTypeRestartsThePoll(): void
	{
		$uriId = $this->createUriId();
		$this->editing->create($uriId, $this->editing->validate(['Yes', 'No'], 3600, false, false));

		self::assertTrue($this->editing->edit($uriId, $this->editing->validate(['Yes', 'No'], 3600, true, false)));
		self::assertSame(1, (int) Question::getByURIId($uriId)['multiple']);
	}

	public function testEditAddsAPollToAPostWithoutOne(): void
	{
		$uriId = $this->createUriId();

		self::assertTrue($this->editing->edit($uriId, $this->editing->validate(['Yes', 'No'], 3600, false, false)));

		self::assertSame(['Yes', 'No'], $this->optionNames($uriId));
		self::assertCount(1, $this->closingJobs($uriId, Question::getByURIId($uriId)['end-time']));
	}

	public function testReceivedCountUpdateKeepsVotes(): void
	{
		$uriId = $this->createUriId();
		$voter = $this->createPublicContact();
		$this->receive($uriId, ['Tacos', 'Pizza', 'Sushi']);
		$this->votes->insert($uriId, 1, $voter);

		$this->receive($uriId, ['Tacos', 'Pizza', 'Sushi'], false, 5);

		self::assertTrue($this->votes->hasVoted($uriId, $voter));
		self::assertSame([5, 5, 5], array_map(intval(...), array_column(QuestionOption::getByURIId($uriId), 'replies')));
	}

	public function testReceivedLongOptionNamesAreComparedTruncated(): void
	{
		$uriId = $this->createUriId();
		$voter = $this->createPublicContact();
		$long  = str_repeat('ä', 300);
		$this->receive($uriId, [$long, 'No']);
		$this->votes->insert($uriId, 0, $voter);

		$this->receive($uriId, [$long, 'No']);

		self::assertTrue($this->votes->hasVoted($uriId, $voter));
	}

	public static function dataModifiedPolls(): array
	{
		return [
			'changed option'  => [['Yes', 'Maybe'], false],
			'reordered'       => [['No', 'Yes'], false],
			'removed option'  => [['Yes'], false],
			'added option'    => [['Yes', 'No', 'Maybe'], false],
			'multiple choice' => [['Yes', 'No'], true],
		];
	}

	#[DataProvider('dataModifiedPolls')]
	public function testReceivedModificationResetsVotes(array $names, bool $multiple): void
	{
		$uriId = $this->createUriId();
		$voter = $this->createPublicContact();
		$this->receive($uriId, ['Yes', 'No']);
		$this->votes->insert($uriId, 0, $voter);

		$this->receive($uriId, $names, $multiple);

		self::assertFalse($this->votes->hasVoted($uriId, $voter));
		self::assertSame($names, $this->optionNames($uriId));
	}

	public function testReceivedVotersCountOfZeroResetsTheVoters(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Tacos', 'Pizza'], true, 1, 3);
		self::assertSame(3, $this->storedVoters($uriId));

		// An edited poll arrives with the votes reset by the remote system
		$this->receive($uriId, ['Tacos', 'Sushi'], true, 0, 0);

		self::assertSame(0, $this->storedVoters($uriId));
	}

	public function testReceivedPollWithoutVotersCountKeepsTheVoters(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Tacos', 'Pizza'], true, 1, 3);

		$this->receive($uriId, ['Tacos', 'Pizza'], true, 1);

		self::assertSame(3, $this->storedVoters($uriId));
	}

	public function testReceivedNewEndTimeSchedulesTheClosingForLocalVoters(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No'], false, 0, null, '2030-01-01 00:00:00');
		$this->votes->insert($uriId, 0, $this->createPublicContact());

		$this->receive($uriId, ['Yes', 'No'], false, 0, null, '2030-01-02 00:00:00');

		$jobs = $this->closingJobs($uriId, '2030-01-02 00:00:00');
		self::assertCount(1, $jobs);
		self::assertSame('2030-01-02 00:05:00', $jobs[0]['next_try']);
	}

	public function testReceivedUnchangedEndTimeSchedulesNothing(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No'], false, 0, null, '2030-01-01 00:00:00');
		$this->votes->insert($uriId, 0, $this->createPublicContact());

		$this->receive($uriId, ['Yes', 'No'], false, 1, 1, '2030-01-01 00:00:00');

		self::assertCount(0, $this->closingJobs($uriId, '2030-01-01 00:00:00'));
	}

	public function testReceivedNewEndTimeWithoutLocalVotersSchedulesNothing(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No'], false, 0, null, '2030-01-01 00:00:00');

		$this->receive($uriId, ['Yes', 'No'], false, 0, null, '2030-01-02 00:00:00');

		self::assertCount(0, $this->closingJobs($uriId, '2030-01-02 00:00:00'));
	}

	public function testReceivedClosedFlagKeepsTheEndTimeOfAnEndedPoll(): void
	{
		$uriId   = $this->createUriId();
		$endTime = DateTimeFormat::utc('now - 1 hour');
		$this->receive($uriId, ['Yes', 'No'], false, 0, null, $endTime);
		$this->votes->insert($uriId, 0, $this->createPublicContact());

		// "closed: true" without a date arrives as the current time
		$closed = DateTimeFormat::utcNow();
		$this->receive($uriId, ['Yes', 'No'], false, 1, 1, $closed);

		self::assertSame($endTime, Question::getByURIId($uriId)['end-time']);
		self::assertCount(0, $this->closingJobs($uriId, $closed));
	}

	public function testReceivedClosedFlagEndsARunningPoll(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No'], false, 0, null, DateTimeFormat::utc('now + 1 day'));
		$this->votes->insert($uriId, 0, $this->createPublicContact());

		$closed = DateTimeFormat::utcNow();
		$this->receive($uriId, ['Yes', 'No'], false, 1, 1, $closed);

		self::assertSame($closed, Question::getByURIId($uriId)['end-time']);
		self::assertCount(1, $this->closingJobs($uriId, $closed));
	}

	public function testRemoveDeletesThePollAndItsVotes(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No']);
		$this->votes->insert($uriId, 0, $this->createPublicContact());

		self::assertTrue($this->editing->remove($uriId));

		self::assertSame([], Question::getByURIId($uriId));
		self::assertSame([], $this->optionNames($uriId));
		self::assertFalse($this->votes->hasVotes($uriId));
	}

	public function testRemoveWithoutPollDoesNothing(): void
	{
		self::assertFalse($this->editing->remove($this->createUriId()));
	}

	public function testReceivedPollStoresTheFetchTime(): void
	{
		$uriId = $this->createUriId();

		$this->receive($uriId, ['Yes', 'No']);

		self::assertGreaterThan(DateTimeFormat::utc('now - 1 minute'), Question::getByURIId($uriId)['last-fetched']);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function outdatedProvider(): array
	{
		return [
			'open, never fetched'                => ['now + 1 day', '', true],
			'open, fetched just now'             => ['now + 1 day', 'now', false],
			'open, fetched a while ago'          => ['now + 1 day', 'now - 5 minutes', true],
			'without end, fetched a while ago'   => ['', 'now - 5 minutes', true],
			'ended, fetched before the end'      => ['now - 1 hour', 'now - 2 hours', true],
			'ended, fetched after the end'       => ['now - 1 hour', 'now - 30 minutes', false],
			'ended long ago, fetched before end' => ['now - 2 days', 'now - 3 days', false],
		];
	}

	#[DataProvider('outdatedProvider')]
	public function testIsOutdated(string $endTime, string $lastFetched, bool $outdated): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No']);
		Question::update($uriId, [
			'end-time'     => $endTime ? DateTimeFormat::utc($endTime) : DBA::NULL_DATETIME,
			'last-fetched' => $lastFetched ? DateTimeFormat::utc($lastFetched) : DBA::NULL_DATETIME,
		]);

		self::assertSame($outdated, $this->editing->isOutdated($uriId));
	}

	/**
	 * @return array{next_try: string}[]
	 */
	private function refreshJobs(int $uriId): array
	{
		return DBA::selectToArray('workerqueue', ['next_try'], ['command' => 'RefreshPoll', 'parameter' => json_encode([$uriId]), 'done' => false]);
	}

	public function testOutdatedPollIsRefreshedInTheBackground(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No'], false, 0, null, DateTimeFormat::utc('now + 1 day'));
		Question::update($uriId, ['last-fetched' => DateTimeFormat::utc('now - 5 minutes')]);

		$this->editing->refreshIfOutdated($uriId);

		self::assertCount(1, $this->refreshJobs($uriId));
	}

	public function testCurrentPollIsNotRefreshed(): void
	{
		$uriId = $this->createUriId();
		$this->receive($uriId, ['Yes', 'No'], false, 0, null, DateTimeFormat::utc('now + 1 day'));

		$this->editing->refreshIfOutdated($uriId);

		self::assertCount(0, $this->refreshJobs($uriId));
	}

	public function testLocalPollIsNeverOutdated(): void
	{
		// Post 20001 of the fixture is a local post
		$this->editing->create(20001, $this->editing->validate(['Yes', 'No'], 3600, false, false));

		self::assertFalse($this->editing->isOutdated(20001));
	}
}
