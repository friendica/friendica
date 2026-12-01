<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Post;

use Friendica\Database\DBA;
use Friendica\Model\Post\Question;
use Friendica\Model\Post\QuestionOption;
use Friendica\Post\PollEditing;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;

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

		Question::update($uriId, ['end-time' => DateTimeFormat::utc('now - 1 minute')]);
		$data = $this->createQuestionActivity($uriId);

		self::assertSame(2, $data['oneOf'][0]['replies']['totalItems']);
		self::assertSame($data['endTime'], $data['closed']);
	}
}
