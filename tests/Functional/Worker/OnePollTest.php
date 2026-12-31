<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Worker;

use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Worker\OnePoll;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;

final class OnePollTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const UID = 1042;

	// friendcontact of user 1042 in api.fixture.php
	private const CONTACT_ID = 3044;

	private const ENTRIES = 6;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		// The remote server is an IP literal from TEST-NET-1, it needs no DNS entry
		DI::config()->set('system', 'block_private_addresses', false);
		DI::config()->set('system', 'dbclean-expire-days', 0);

		// A regular poll fetches the entries 0 to 2
		DI::config()->set('system', 'max_feed_items', 2);

		DBA::update('contact', ['network' => Protocol::FEED, 'poll' => 'https://192.0.2.10/feed'], ['id' => self::CONTACT_ID]);

		$this->httpRequestHandler->setHandler(fn (): PromiseInterface => Create::promiseFor(new Response(200, ['Content-Type' => 'application/rss+xml'], $this->getFeed())));
	}

	protected function tearDown(): void
	{
		$this->tearDownHandler();

		parent::tearDown();
	}

	private function getFeed(): string
	{
		$items = '';
		for ($i = 0; $i < self::ENTRIES; $i++) {
			$date = DateTimeFormat::utc('now - ' . ($i + 1) . ' months', DateTimeFormat::ATOM);
			$items .= '<item><title>Entry ' . $i . '</title><description>Text ' . $i . '</description><guid isPermaLink="false">entry-' . $i . '</guid><pubDate>' . $date . '</pubDate></item>';
		}

		return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Feed</title>' . $items . '</channel></rss>';
	}

	private function countPosts(): int
	{
		return DBA::count('post-user', ['uid' => self::UID, 'network' => Protocol::FEED]);
	}

	public function testRegularPollIsLimited(): void
	{
		OnePoll::execute(self::CONTACT_ID);

		self::assertSame(3, $this->countPosts());
	}

	public function testAllEntriesAreFetched(): void
	{
		OnePoll::execute(self::CONTACT_ID, 'all');

		self::assertSame(self::ENTRIES, $this->countPosts());
	}

	public function testMirroredFeedOnlyFetchesTheLatestEntries(): void
	{
		DBA::update('contact', ['remote_self' => LocalRelationship::MIRROR_OWN_POST], ['id' => self::CONTACT_ID]);

		OnePoll::execute(self::CONTACT_ID, 'all');

		self::assertSame(3, DBA::count('delayed-post', ['uid' => self::UID]));
	}
}
