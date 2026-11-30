<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Post;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Post\Question;
use Friendica\Model\Post\QuestionOption;
use Friendica\Post\Exception\InvalidPollException;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;

class QuestionTest extends FixtureTestCase
{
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

	public function testIsModifiedIsFalseForUnknownQuestions(): void
	{
		self::assertFalse(Question::isModified($this->createUriId(), false, ['Yes', 'No']));
	}

	public function testIsModifiedDetectsChanges(): void
	{
		$uriId = $this->createUriId();
		$this->storeQuestion($uriId, ['Yes', 'No']);

		self::assertFalse(Question::isModified($uriId, false, ['Yes', 'No']));
		self::assertTrue(Question::isModified($uriId, false, ['Yes', 'Maybe']));
		self::assertTrue(Question::isModified($uriId, false, ['No', 'Yes']));
		self::assertTrue(Question::isModified($uriId, false, ['Yes']));
		self::assertTrue(Question::isModified($uriId, false, ['Yes', 'No', 'Maybe']));
		self::assertTrue(Question::isModified($uriId, true, ['Yes', 'No']));
	}

	public function testIsModifiedComparesTruncatedNames(): void
	{
		$uriId = $this->createUriId();
		$long  = str_repeat('ä', 300);
		$this->storeQuestion($uriId, [$long, 'No']);

		self::assertFalse(Question::isModified($uriId, false, [$long, 'No']));
	}

	public function testDeleteFromRemovesTrailingOptions(): void
	{
		$uriId = $this->createUriId();
		$this->storeQuestion($uriId, ['A', 'B', 'C']);

		QuestionOption::deleteFrom($uriId, 1);

		self::assertSame(['A'], $this->optionNames($uriId));
	}

	public function testCountUpdateKeepsVotes(): void
	{
		$uriId = $this->createUriId();
		$voter = $this->createPublicContact();
		$this->storeQuestion($uriId, ['Tacos', 'Pizza', 'Sushi']);
		DI::pollVoteRepository()->insert($uriId, 1, $voter);

		$this->storeQuestion($uriId, ['Tacos', 'Pizza', 'Sushi'], false, 5);

		self::assertTrue(DI::pollVoteRepository()->hasVoted($uriId, $voter));
	}

	public function testChangedOptionsResetVotesAndRemoveStaleOptions(): void
	{
		$uriId = $this->createUriId();
		$voter = $this->createPublicContact();
		$this->storeQuestion($uriId, ['Tacos', 'Pizza', 'Sushi']);
		DI::pollVoteRepository()->insert($uriId, 1, $voter);

		$this->storeQuestion($uriId, ['Tacos', 'Sushi']);

		self::assertFalse(DI::pollVoteRepository()->hasVoted($uriId, $voter));
		self::assertSame(['Tacos', 'Sushi'], $this->optionNames($uriId));
	}

	public function testChangedChoiceTypeResetsVotes(): void
	{
		$uriId = $this->createUriId();
		$voter = $this->createPublicContact();
		$this->storeQuestion($uriId, ['Yes', 'No']);
		DI::pollVoteRepository()->insert($uriId, 0, $voter);

		$this->storeQuestion($uriId, ['Yes', 'No'], true);

		self::assertFalse(DI::pollVoteRepository()->hasVoted($uriId, $voter));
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

	public function testVotersAreKeptWhenTheRemoteSendsNoCount(): void
	{
		$uriId = $this->createUriId();
		$this->storeQuestion($uriId, ['Tacos', 'Pizza'], true, 1, 3);

		$this->storeQuestion($uriId, ['Tacos', 'Pizza'], true, 1);

		self::assertSame(3, $this->storedVoters($uriId));
	}

	public function testIncomingVotersCountOfZeroIsKept(): void
	{
		self::assertSame(0, $this->processQuestion(['toot:votersCount' => [['@value' => 0]]])['voters']);
	}

	public function testMissingIncomingVotersCountIsNull(): void
	{
		self::assertNull($this->processQuestion([])['voters']);
	}

	public function testValidateReturnsTheQuestionData(): void
	{
		self::assertSame(
			['options' => ['Yes', 'No'], 'expires-in' => 3600, 'multiple' => true, 'hide-totals' => false],
			Question::validate([' Yes ', 'No'], 3600, true, false),
		);
	}

	public static function dataInvalidQuestions(): array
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

	#[DataProvider('dataInvalidQuestions')]
	public function testValidateRejectsInvalidQuestions(array $options, int $expiresIn): void
	{
		$this->expectException(InvalidPollException::class);
		Question::validate($options, $expiresIn, false, false);
	}

	public function testInsertStoresTheQuestion(): void
	{
		$uriId = $this->createUriId();

		Question::insert($uriId, Question::validate(['Yes', 'No'], 3600, false, true));

		$question = Question::getByURIId($uriId);
		self::assertSame(0, (int) $question['voters']);
		self::assertSame(1, (int) $question['hide-totals']);
		self::assertEqualsWithDelta(time() + 3600, strtotime($question['end-time'] . ' UTC'), 60);
		self::assertSame(['Yes', 'No'], $this->optionNames($uriId));
	}

	private function createQuestionActivity(int $uriId): array
	{
		$method = new \ReflectionMethod(Transmitter::class, 'createQuestion');
		return $method->invoke(null, $uriId);
	}

	public function testCreateQuestionForSingleChoice(): void
	{
		$uriId = $this->createUriId();
		Question::insert($uriId, Question::validate(['Yes', 'No'], 3600, false, false));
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
		Question::insert($uriId, Question::validate(['Yes', 'No'], 3600, true, false));

		$data = $this->createQuestionActivity($uriId);

		self::assertArrayNotHasKey('oneOf', $data);
		self::assertCount(2, $data['anyOf']);
	}

	public function testCreateQuestionHidesTotalsUntilClosed(): void
	{
		$uriId = $this->createUriId();
		Question::insert($uriId, Question::validate(['Yes', 'No'], 3600, false, true));
		QuestionOption::update($uriId, 0, ['replies' => 2]);
		Question::update($uriId, ['voters' => 2]);

		self::assertSame(0, $this->createQuestionActivity($uriId)['oneOf'][0]['replies']['totalItems']);

		Question::update($uriId, ['end-time' => DateTimeFormat::utc('now - 1 minute')]);
		$data = $this->createQuestionActivity($uriId);

		self::assertSame(2, $data['oneOf'][0]['replies']['totalItems']);
		self::assertSame($data['endTime'], $data['closed']);
	}

	private function closingJobs(int $uriId): array
	{
		return DBA::selectToArray('workerqueue', ['next_try'], ['command' => 'UpdatePoll', 'parameter' => json_encode([$uriId, true]), 'done' => false]);
	}

	public function testEditWithoutChangesKeepsVotesAndEndTime(): void
	{
		$uriId = $this->createUriId();
		Question::insert($uriId, Question::validate(['Yes', 'No'], 3600, false, false));
		Question::update($uriId, ['end-time' => '2030-01-01 00:00:00']);
		DI::pollVoteRepository()->insert($uriId, 0, $this->createPublicContact());

		self::assertFalse(Question::edit($uriId, Question::validate(['Yes', 'No'], 86400, false, true)));

		$question = Question::getByURIId($uriId);
		self::assertSame('2030-01-01 00:00:00', $question['end-time']);
		self::assertSame(1, (int) $question['hide-totals']);
		self::assertSame(1, DBA::count('post-question-vote', ['uri-id' => $uriId]));
	}

	public function testEditWithChangedOptionsRestartsTheQuestion(): void
	{
		$uriId = $this->createUriId();
		Question::insert($uriId, Question::validate(['Yes', 'No', 'Maybe'], 3600, false, false));
		DI::pollVoteRepository()->insert($uriId, 0, $this->createPublicContact());

		self::assertTrue(Question::edit($uriId, Question::validate(['Yes', 'No'], 86400, false, false)));

		$question = Question::getByURIId($uriId);
		self::assertEqualsWithDelta(time() + 86400, strtotime($question['end-time'] . ' UTC'), 60);
		self::assertSame(['Yes', 'No'], $this->optionNames($uriId));
		self::assertSame(0, DBA::count('post-question-vote', ['uri-id' => $uriId]));

		$jobs = $this->closingJobs($uriId);
		self::assertCount(1, $jobs);
		self::assertSame($question['end-time'], $jobs[0]['next_try']);
	}

	public function testEditWithChangedChoiceTypeRestartsTheQuestion(): void
	{
		$uriId = $this->createUriId();
		Question::insert($uriId, Question::validate(['Yes', 'No'], 3600, false, false));

		self::assertTrue(Question::edit($uriId, Question::validate(['Yes', 'No'], 3600, true, false)));
		self::assertSame(1, (int) Question::getByURIId($uriId)['multiple']);
	}

	public function testEditAddsAQuestionToAPostWithoutOne(): void
	{
		$uriId = $this->createUriId();

		self::assertTrue(Question::edit($uriId, Question::validate(['Yes', 'No'], 3600, false, false)));

		self::assertSame(['Yes', 'No'], $this->optionNames($uriId));
		self::assertCount(1, $this->closingJobs($uriId));
	}
}
