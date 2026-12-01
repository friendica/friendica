<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Worker;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\ItemURI;
use Friendica\Model\Post\Question;
use Friendica\Model\Post\QuestionOption;
use Friendica\Model\Post\UserNotification;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Worker\SendPollVote;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

final class SendPollVoteTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// Post 20007 of the fixture is a remote post of friendcontact (3045), visible to user 1042
	private const URI_ID = 20007;
	private const UID    = 1042;

	// IP host: the HTTP client drops unresolvable host names before the mock handler.
	private const AUTHOR = 'https://192.0.2.10/users/alice';
	private const INBOX  = 'https://192.0.2.10/users/alice/inbox';

	/** @var array<int, array<string, mixed>> */
	private array $requests = [];

	private int $authorId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);

		// The question is authored by a remote actor, so the votes go to its inbox
		DBA::update('contact', ['url' => self::AUTHOR, 'nurl' => self::AUTHOR], ['id' => 3045]);
		DBA::insert('apcontact', [
			'url'     => self::AUTHOR,
			'uri-id'  => ItemURI::getIdByURI(self::AUTHOR),
			'type'    => 'Person',
			'inbox'   => self::INBOX,
			'pubkey'  => 'key',
			'updated' => DateTimeFormat::utcNow(),
		]);

		Question::update(self::URI_ID, ['multiple' => true, 'end-time' => DateTimeFormat::utc('now + 1 day')]);
		foreach (['Tacos', 'Pizza', 'Sushi'] as $id => $name) {
			QuestionOption::update(self::URI_ID, $id, ['name' => $name, 'replies' => 0]);
		}

		$this->authorId = Contact::getPublicIdByUserId(self::UID);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	/**
	 * @param int[] $statusCodes Response codes of the remote inbox, in the order of the requests
	 */
	private function respondWith(array $statusCodes): void
	{
		$this->httpRequestHandler->setHandler(new MockHandler(array_map(fn (int $code): Response => new Response($code), $statusCodes)));
		$this->httpRequestHandler->push(Middleware::history($this->requests));
	}

	private function storeVotes(int ...$choices): void
	{
		foreach ($choices as $choice) {
			DI::pollVoteRepository()->insert(self::URI_ID, $choice, $this->authorId);
		}
	}

	/**
	 * Run the worker as a queue entry, like the worker process does
	 */
	private function runQueued(int $retrial, int ...$choices): int
	{
		DBA::insert('workerqueue', [
			'command'   => 'SendPollVote',
			'parameter' => json_encode([self::UID, self::URI_ID, ...$choices]),
			'priority'  => 20,
			'created'   => DateTimeFormat::utcNow(),
			'retrial'   => $retrial,
		]);
		$id = DBA::lastInsertId();
		DI::appHelper()->setQueue(DBA::selectFirst('workerqueue', [], ['id' => $id]));

		SendPollVote::execute(self::UID, self::URI_ID, ...$choices);

		return $id;
	}

	/**
	 * @return string[] Names of the options in the sent votes
	 */
	private function sentNames(): array
	{
		return array_map(fn (array $transaction): mixed => json_decode((string) $transaction['request']->getBody(), true)['object']['name'], $this->requests);
	}

	public function testSendsTheChoicesOneAfterAnother(): void
	{
		$this->storeVotes(0, 2);
		$this->respondWith([202, 202]);

		SendPollVote::execute(self::UID, self::URI_ID, 0, 2);

		self::assertSame(['Tacos', 'Sushi'], $this->sentNames());
		foreach ($this->requests as $transaction) {
			self::assertSame(self::INBOX, (string) $transaction['request']->getUri());
		}
	}

	public function testSkipsChoicesThatAreGone(): void
	{
		// The vote for "Pizza" has been removed in the meantime, e.g. by an edit of the question
		$this->storeVotes(0);
		$this->respondWith([202]);

		SendPollVote::execute(self::UID, self::URI_ID, 0, 1);

		self::assertSame(['Tacos'], $this->sentNames());
	}

	public function testFailedDeliveryIsRetried(): void
	{
		$this->storeVotes(0, 1);
		$this->respondWith([500]);

		$id = $this->runQueued(0, 0, 1);

		self::assertCount(1, $this->requests);
		self::assertGreaterThan(0, DBA::selectFirst('workerqueue', ['retrial'], ['id' => $id])['retrial']);
		self::assertSame([0, 1], DI::pollVoteRepository()->getChoices(self::URI_ID, $this->authorId));
	}

	public function testVotesAreRemovedWhenTheRetriesAreExhausted(): void
	{
		DI::config()->set('system', 'worker_defer_limit', 3);
		$this->storeVotes(0, 1);
		$this->respondWith([500]);

		$this->runQueued(3, 0, 1);

		self::assertFalse(DI::pollVoteRepository()->hasVoted(self::URI_ID, $this->authorId));
		self::assertSame(1, DBA::count('notification', ['uid' => self::UID, 'type' => UserNotification::TYPE_POLL_VOTE_FAILED, 'target-uri-id' => self::URI_ID]));
	}

	public function testRetriedVoteDoesNotNotify(): void
	{
		$this->storeVotes(0);
		$this->respondWith([500]);

		$this->runQueued(0, 0);

		self::assertSame(0, DBA::count('notification', ['uid' => self::UID, 'type' => UserNotification::TYPE_POLL_VOTE_FAILED]));
	}

	public function testOnlyTheUnsentChoicesAreRetriedAfterAPartialFailure(): void
	{
		$this->storeVotes(0, 1, 2);
		$this->respondWith([202, 500]);

		$id = $this->runQueued(0, 0, 1, 2);

		self::assertSame(['Tacos', 'Pizza'], $this->sentNames());
		self::assertSame(0, DBA::selectFirst('workerqueue', ['retrial'], ['id' => $id])['retrial']);
		self::assertTrue(DBA::exists('workerqueue', ['command' => 'SendPollVote', 'parameter' => json_encode([self::UID, self::URI_ID, 1, 2]), 'done' => false]));
		self::assertSame([0, 1, 2], DI::pollVoteRepository()->getChoices(self::URI_ID, $this->authorId));
	}
}
