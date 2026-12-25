<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Post;

use Friendica\Base\Database\DBA;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Feature\Poll\PollEditing;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Delivery\Protocol\ActivityPub\Receiver;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;

class QuestionTest extends FixtureTestCase
{
	private function createUriId(): int
	{
		DBA::insert('item-uri', ['uri' => 'https://mastodon.example/statuses/' . uniqid()]);
		return DBA::lastInsertId();
	}

	private function createPoll(int $uriId, array $options, bool $multiple, bool $hideTotals): void
	{
		$editing = $this->dice->create(PollEditing::class);
		$editing->create($uriId, $editing->validate($options, 3600, $multiple, $hideTotals));
	}

	private function storeQuestion(int $uriId, array $names, bool $multiple = false, int $replies = 0, ?int $voters = null): void
	{
		$options = array_map(fn ($name): array => ['name' => $name, 'replies' => $replies], $names);

		$method = new \ReflectionMethod(Processor::class, 'storeQuestion');
		$method->invoke(null, ['type' => 'as:Update', 'question' => ['multiple' => $multiple, 'voters' => $voters, 'options' => $options]], ['uri-id' => $uriId]);
	}

	private function storedVoters(int $uriId): ?int
	{
		$voters = DBA::selectFirst('post-question', ['voters'], ['uri-id' => $uriId])['voters'] ?? null;
		return isset($voters) ? (int) $voters : null;
	}

	/**
	 * Parse a question like an incoming ActivityPub object
	 */
	private function processQuestion(array $votersCount): array
	{
		$option = fn (string $name): array => [
			'@type'      => 'as:Note',
			'as:name'    => [['@value' => $name]],
			'as:replies' => [['as:totalItems' => [['@value' => 0]]]],
		];

		$method = new \ReflectionMethod(Receiver::class, 'processQuestion');
		return $method->invoke(null, ['as:anyOf' => [$option('Tacos'), $option('Pizza')]] + $votersCount);
	}

	private function optionNames(int $uriId): array
	{
		return array_column(QuestionOption::getByURIId($uriId), 'name');
	}

	public function testDeleteFromRemovesTrailingOptions(): void
	{
		$uriId = $this->createUriId();
		$this->storeQuestion($uriId, ['A', 'B', 'C']);

		QuestionOption::deleteFrom($uriId, 1);

		self::assertSame(['A'], $this->optionNames($uriId));
	}

	public function testVotersAreResetWhenTheRemoteCountIsZero(): void
	{
		$uriId = $this->createUriId();
		$this->storeQuestion($uriId, ['Tacos', 'Pizza'], true, 1, 3);
		self::assertSame(3, $this->storedVoters($uriId));

		// An edited question arrives with the votes reset by the remote system
		$this->storeQuestion($uriId, ['Tacos', 'Sushi'], true, 0, 0);

		self::assertSame(0, $this->storedVoters($uriId));
	}

	public function testIncomingVotersCountOfZeroIsKept(): void
	{
		self::assertSame(0, $this->processQuestion(['toot:votersCount' => [['@value' => 0]]])['voters']);
	}

	public function testMissingIncomingVotersCountIsNull(): void
	{
		self::assertNull($this->processQuestion([])['voters']);
	}

	private function createQuestionActivity(int $uriId): array
	{
		$method = new \ReflectionMethod(Transmitter::class, 'createQuestion');
		return $method->invoke(null, $uriId);
	}

	public function testCreateQuestionForSingleChoice(): void
	{
		$uriId = $this->createUriId();
		$this->createPoll($uriId, ['Yes', 'No'], false, false);
		QuestionOption::update($uriId, 0, ['replies' => 2]);
		Question::update($uriId, ['voters' => 2]);

		$data = $this->createQuestionActivity($uriId);

		self::assertArrayNotHasKey('anyOf', $data);
		self::assertSame(['type' => 'Note', 'name' => 'Yes', 'replies' => ['type' => 'Collection', 'totalItems' => 2]], $data['oneOf'][0]);
		self::assertSame(2, $data['votersCount']);
		self::assertArrayHasKey('endTime', $data);
		self::assertArrayNotHasKey('closed', $data);
	}

	public function testCreateQuestionForMultipleChoice(): void
	{
		$uriId = $this->createUriId();
		$this->createPoll($uriId, ['Yes', 'No'], true, false);

		$data = $this->createQuestionActivity($uriId);

		self::assertArrayNotHasKey('oneOf', $data);
		self::assertCount(2, $data['anyOf']);
	}

	public function testCreateQuestionHidesTotalsUntilClosed(): void
	{
		$uriId = $this->createUriId();
		$this->createPoll($uriId, ['Yes', 'No'], false, true);
		QuestionOption::update($uriId, 0, ['replies' => 2]);
		Question::update($uriId, ['voters' => 2]);

		self::assertSame(0, $this->createQuestionActivity($uriId)['oneOf'][0]['replies']['totalItems']);

		// Like on Mastodon, only the counts of the options are hidden
		self::assertSame(2, $this->createQuestionActivity($uriId)['votersCount']);

		Question::update($uriId, ['end-time' => DateTimeFormat::utc('now - 1 minute')]);
		$data = $this->createQuestionActivity($uriId);

		self::assertSame(2, $data['oneOf'][0]['replies']['totalItems']);
		self::assertSame($data['endTime'], $data['closed']);
	}

	public function testIncomingOptionsWithoutCountsAreKept(): void
	{
		// Hidden counts are transmitted without a number
		$question = Receiver::processQuestion(['as:oneOf' => [
			['@type' => 'as:Note', 'as:name' => [['@value' => 'Tacos']]],
			['@type' => 'as:Note', 'as:name' => [['@value' => 'Pizza']], 'as:replies' => [['@type' => 'as:Collection']]],
		]]);

		self::assertSame([['name' => 'Tacos', 'replies' => 0], ['name' => 'Pizza', 'replies' => 0]], $question['options']);
	}

	public function testIncomingOptionNameFallsBackToTheContent(): void
	{
		$question = Receiver::processQuestion(['as:oneOf' => [['@type' => 'as:Note', 'as:content' => [['@value' => 'Tacos']]]]]);

		self::assertSame('Tacos', $question['options'][0]['name']);
	}

	public function testIncomingClosedDateIsTheEndTime(): void
	{
		$question = Receiver::processQuestion(['as:oneOf' => [['@type' => 'as:Note', 'as:name' => [['@value' => 'Tacos']]]], 'as:closed' => [['@value' => '2026-01-01T10:00:00Z']], 'as:endTime' => [['@value' => '2026-02-01T10:00:00Z']]]);

		self::assertSame('2026-01-01T10:00:00Z', $question['end-time']);
	}

	public function testIncomingClosedFlagEndsThePoll(): void
	{
		$question = Receiver::processQuestion(['as:anyOf' => [['@type' => 'as:Note', 'as:name' => [['@value' => 'Tacos']]]], 'as:closed' => [['@value' => true]]]);

		self::assertLessThanOrEqual(DateTimeFormat::utcNow(), $question['end-time']);
		self::assertGreaterThan(DateTimeFormat::utc('now - 1 minute'), $question['end-time']);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: bool}>
	 */
	public static function outdatedProvider(): array
	{
		return [
			'running, fetched long ago'          => ['now + 1 day', 'now - 2 hours', true],
			'running, fetched recently'          => ['now + 1 day', 'now - 10 minutes', false],
			'running, never fetched'             => ['now + 1 day', '', true],
			'ended today, fetched before end'    => ['now - 1 hour', 'now - 2 hours', true],
			'ended today, fetched after end'     => ['now - 1 hour', 'now - 30 minutes', false],
			'ended long ago, fetched before end' => ['now - 2 days', 'now - 3 days', false],
			'without end'                        => ['', 'now - 2 hours', false],
		];
	}

	#[DataProvider('outdatedProvider')]
	public function testOutdatedRemoteQuestions(string $endTime, string $lastFetched, bool $outdated): void
	{
		// Post 20002 of the fixture becomes a remote post that user 1042 has got
		DBA::update('post-user', ['origin' => false], ['uri-id' => 20002]);
		$this->storeQuestion(20002, ['Yes', 'No']);
		Question::update(20002, [
			'end-time'     => $endTime ? DateTimeFormat::utc($endTime) : DBA::NULL_DATETIME,
			'last-fetched' => $lastFetched ? DateTimeFormat::utc($lastFetched) : DBA::NULL_DATETIME,
		]);

		self::assertSame($outdated, in_array(20002, Question::getOutdatedRemoteUriIds(DateTimeFormat::utc('now - 1 hour')), true));
	}

	public function testOutdatedQuestionsSkipLocalPolls(): void
	{
		// Post 20001 of the fixture is a local post of user 1042
		$this->storeQuestion(20001, ['Yes', 'No']);
		Question::update(20001, ['end-time' => DateTimeFormat::utc('now + 1 day'), 'last-fetched' => DBA::NULL_DATETIME]);

		self::assertNotContains(20001, Question::getOutdatedRemoteUriIds(DateTimeFormat::utc('now - 1 hour')));
	}

	public function testOutdatedQuestionsSkipPollsWithoutLocalUsers(): void
	{
		// Post 20007 of the fixture is only stored as a public post
		$this->storeQuestion(20007, ['Yes', 'No']);
		Question::update(20007, ['end-time' => DateTimeFormat::utc('now + 1 day'), 'last-fetched' => DBA::NULL_DATETIME]);

		self::assertNotContains(20007, Question::getOutdatedRemoteUriIds(DateTimeFormat::utc('now - 1 hour')));
	}
}
