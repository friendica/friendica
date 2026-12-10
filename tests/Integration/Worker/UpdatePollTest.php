<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Worker;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Feature\Notification\UserNotification;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Delivery\Worker\RefreshPoll;
use Friendica\Delivery\Worker\UpdatePoll;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

final class UpdatePollTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// Post 20007 of the fixture is a remote post of friendcontact (3045), visible to user 1042
	private const URI_ID = 20007;
	private const UID    = 1042;

	// IP host: the HTTP client drops unresolvable host names before the mock handler.
	private const AUTHOR = 'https://192.0.2.10/users/alice';
	private const OBJECT = 'https://192.0.2.10/objects/7';

	/** @var array<int, array<string, mixed>> */
	private array $requests = [];

	private string $endTime;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);

		DBA::update('item-uri', ['uri' => self::OBJECT], ['id' => self::URI_ID]);

		$this->endTime = DateTimeFormat::utc('now - 5 minutes');
		Question::update(self::URI_ID, ['multiple' => false, 'voters' => 1, 'end-time' => $this->endTime]);
		foreach (['Tacos', 'Pizza'] as $id => $name) {
			QuestionOption::update(self::URI_ID, $id, ['name' => $name, 'replies' => 1 - $id]);
		}

		DI::pollVoteRepository()->insert(self::URI_ID, 0, Contact::getPublicIdByUserId(self::UID));
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	private function respondWith(Response $response): void
	{
		$this->httpRequestHandler->setHandler(new MockHandler([$response]));
		$this->httpRequestHandler->push(Middleware::history($this->requests));
	}

	/**
	 * @param int[] $replies Counts of the options
	 */
	private function remoteQuestion(array $replies, int $voters, string $endTime, bool $closedFlagOnly = false): Response
	{
		$options = [];
		foreach (['Tacos', 'Pizza'] as $id => $name) {
			$options[] = ['type' => 'Note', 'name' => $name, 'replies' => ['type' => 'Collection', 'totalItems' => $replies[$id]]];
		}

		$question = [
			'@context'     => ['https://www.w3.org/ns/activitystreams', ['toot' => 'http://joinmastodon.org/ns#', 'votersCount' => 'toot:votersCount']],
			'id'           => self::OBJECT,
			'type'         => 'Question',
			'attributedTo' => self::AUTHOR,
			'content'      => 'Lunch?',
			'endTime'      => DateTimeFormat::utc($endTime, DateTimeFormat::ATOM),
			'votersCount'  => $voters,
			'oneOf'        => $options,
		];

		if ($closedFlagOnly) {
			// Some systems only set "closed" to "true" and don't send the end time
			unset($question['endTime']);
			$question['closed'] = true;
		} elseif ($endTime <= DateTimeFormat::utcNow()) {
			$question['closed'] = $question['endTime'];
		}

		return new Response(200, ['Content-Type' => 'application/activity+json'], json_encode($question));
	}

	private function pollNotifications(): int
	{
		return DBA::count('notification', ['uid' => self::UID, 'type' => UserNotification::TYPE_POLL, 'target-uri-id' => self::URI_ID]);
	}

	public function testFinalCheckFetchesTheFinalCounts(): void
	{
		$this->respondWith($this->remoteQuestion([4, 3], 7, $this->endTime));

		UpdatePoll::execute(self::URI_ID, $this->endTime);

		self::assertCount(1, $this->requests);
		self::assertSame(self::OBJECT, (string) $this->requests[0]['request']->getUri());
		self::assertSame([4, 3], array_map(intval(...), array_column(QuestionOption::getByURIId(self::URI_ID), 'replies')));
		self::assertSame(7, (int) Question::getByURIId(self::URI_ID)['voters']);
		self::assertSame(1, $this->pollNotifications());
	}

	public function testFinalCheckNotifiesWhenThePollCannotBeFetched(): void
	{
		$this->respondWith(new Response(404));

		UpdatePoll::execute(self::URI_ID, $this->endTime);

		self::assertSame([1, 0], array_map(intval(...), array_column(QuestionOption::getByURIId(self::URI_ID), 'replies')));
		self::assertSame(1, $this->pollNotifications());
	}

	public function testFinalCheckOfAPollWithClosedFlagNotifiesOnce(): void
	{
		$this->respondWith($this->remoteQuestion([4, 3], 7, $this->endTime, true));

		UpdatePoll::execute(self::URI_ID, $this->endTime);

		self::assertSame($this->endTime, Question::getByURIId(self::URI_ID)['end-time']);
		self::assertSame(0, DBA::count('workerqueue', ['command' => 'UpdatePoll', 'done' => false]));
		self::assertSame(1, $this->pollNotifications());
	}

	public function testFailedFetchOfARunningPollStoresTheFetchTime(): void
	{
		Question::update(self::URI_ID, ['end-time' => DateTimeFormat::utc('now + 1 day')]);
		$this->respondWith(new Response(404));

		RefreshPoll::execute(self::URI_ID);

		self::assertGreaterThan(DateTimeFormat::utc('now - 1 minute'), Question::getByURIId(self::URI_ID)['last-fetched']);
	}

	public function testFailedFinalCheckIsRetriedByTheCron(): void
	{
		// The cron job only fetches polls that a local user has got
		Item::storeForUserByUriId(self::URI_ID, self::UID);

		$this->respondWith(new Response(404));

		UpdatePoll::execute(self::URI_ID, $this->endTime);

		self::assertLessThan($this->endTime, Question::getByURIId(self::URI_ID)['last-fetched']);
		self::assertContains(self::URI_ID, Question::getOutdatedRemoteUriIds(DateTimeFormat::utc('now - 1 hour')));
	}

	public function testExtendedPollIsNotClosed(): void
	{
		// The author extended the poll in the meantime
		$this->respondWith($this->remoteQuestion([1, 0], 1, DateTimeFormat::utc('now + 1 day')));

		UpdatePoll::execute(self::URI_ID, $this->endTime);

		self::assertSame(0, $this->pollNotifications());
	}
}
