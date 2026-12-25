<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon\Polls;

use Friendica\Delivery\Http\Router;
use Friendica\Base\App\EarlyExitException;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Delivery\Module\Api\Mastodon\Polls\Votes;
use Friendica\Test\ApiTestCase;
use Friendica\Base\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

final class VotesTest extends ApiTestCase
{
	private int $questionId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->useHttpMethod(Router::POST);

		// Post 20001 of the fixture is visible to user 1042
		Question::update(20001, ['multiple' => false, 'end-time' => DateTimeFormat::utc('now + 1 day')]);
		QuestionOption::update(20001, 0, ['name' => 'Yes', 'replies' => 3]);
		QuestionOption::update(20001, 1, ['name' => 'No', 'replies' => 1]);

		// The author of a poll can't vote on it, so the local poll gets another author
		foreach (['post', 'post-user', 'post-thread', 'post-thread-user'] as $table) {
			DBA::update($table, ['author-id' => 3043], ['uri-id' => 20001]);
		}

		$this->questionId = (int) DI::dba()->selectFirst('post-question', ['id'], ['uri-id' => 20001])['id'];
	}

	/**
	 * The route parameters are strings, like the router passes them on
	 */
	private function vote(array $choices, int $id = 0): ResponseInterface
	{
		$request = (new ServerRequest('POST', 'https://friendica.local/api/v1/polls/' . ($id ?: $this->questionId) . '/votes'))
			->withParsedBody(['choices' => $choices]);

		$module = new Votes(DI::mstdnPoll(), DI::pollVoting(), DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), [], ['id' => (string) ($id ?: $this->questionId)], DI::eventDispatcher());

		try {
			return $module->handleRequest($request);
		} catch (EarlyExitException $e) { // @phpstan-ignore catch.neverThrown
			return $e->getResponse();
		}
	}

	public function testVoteReturnsThePollWithTheOwnVote(): void
	{
		$response = $this->vote(['1']);

		self::assertSame(200, $response->getStatusCode());
		$json = $this->toJson($response);
		self::assertSame((string) $this->questionId, $json->id);
		self::assertTrue($json->voted);
		self::assertSame([1], $json->own_votes);
	}

	public function testSecondVoteIsRejected(): void
	{
		$this->vote([0]);

		self::assertSame(422, $this->vote([1])->getStatusCode());
	}

	public function testInvalidChoiceIsRejected(): void
	{
		self::assertSame(422, $this->vote([5])->getStatusCode());
	}

	public function testUnknownPollIsNotFound(): void
	{
		self::assertSame(404, $this->vote([0], 999999)->getStatusCode());
	}
}
