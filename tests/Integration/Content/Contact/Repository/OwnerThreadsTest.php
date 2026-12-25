<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\Contact\Repository;

use Friendica\Content\Contact\Repository\OwnerThreads;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

class OwnerThreadsTest extends FixtureTestCase
{
	private const UID = 1042;

	// Public contacts of the news feed and of the audio podcast
	private const NEWS    = 3901;
	private const PODCAST = 3903;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../../../Fixtures/media-type/fixture.php', DI::dba());
		$this->loadFixture(__DIR__ . '/../../../../Fixtures/feeds/fixture.php', DI::dba());
	}

	protected function tearDown(): void
	{
		DBA::e('SET FOREIGN_KEY_CHECKS = 1');

		parent::tearDown();
	}

	public function testUnseenThreadsAreOrderedByCreation(): void
	{
		$uriIds = $this->dice->create(OwnerThreads::class)->getUnseenThreadIdsByCreation(self::UID, [self::NEWS, self::PODCAST], 5);

		// 20911 is unseen, but not visible, 20912 is seen
		self::assertSame([20913, 20910], $uriIds);
	}

	public function testUnseenThreadsAreLimited(): void
	{
		$uriIds = $this->dice->create(OwnerThreads::class)->getUnseenThreadIdsByCreation(self::UID, [self::NEWS, self::PODCAST], 1);

		self::assertSame([20913], $uriIds);
	}

	public function testUnseenThreadsOfOtherOwnersAreIgnored(): void
	{
		$uriIds = $this->dice->create(OwnerThreads::class)->getUnseenThreadIdsByCreation(self::UID, [self::PODCAST], 5);

		self::assertSame([20913], $uriIds);
	}

	public function testLatestThreadPerOwner(): void
	{
		$latest = $this->dice->create(OwnerThreads::class)->getLatestThreadIdPerOwner(self::UID, [self::NEWS, self::PODCAST]);

		self::assertSame(20913, $latest[self::PODCAST] ?? null);
	}

	public function testLatestThreadFallsBackToTheNewestVisibleThread(): void
	{
		$latest = $this->dice->create(OwnerThreads::class)->getLatestThreadIdPerOwner(self::UID, [self::NEWS, self::PODCAST]);

		// The newest thread of the news feed (20911) isn't visible
		self::assertSame(20910, $latest[self::NEWS] ?? null);
	}

	public function testLatestThreadIsMissingForOwnersWithoutThreads(): void
	{
		$latest = $this->dice->create(OwnerThreads::class)->getLatestThreadIdPerOwner(self::UID, [3905]);

		self::assertSame([], $latest);
	}

	public function testUserRowTakesPrecedenceOverThePublicRow(): void
	{
		// The public rows (uid 0) don't need to satisfy the foreign keys for this test
		DBA::e('SET FOREIGN_KEY_CHECKS = 0');

		// 20920 exists as public row and as user row. Only the public row is visible in post-user,
		// but the user row takes precedence, so the thread must not show up.
		// 20921 exists only as public row and is visible, it serves as a control.
		foreach ([20920, 20921] as $uriId) {
			DBA::insert('item-uri', ['id' => $uriId, 'uri' => 'https://feeds.example/entry/' . $uriId, 'guid' => 'feeds-' . $uriId]);
			DBA::insert('post-user', ['uri-id' => $uriId, 'uid' => 0, 'owner-id' => self::NEWS, 'author-id' => self::NEWS, 'visible' => 1, 'deleted' => 0]);
			DBA::insert('post-thread-user', ['uri-id' => $uriId, 'uid' => 0, 'owner-id' => self::NEWS, 'author-id' => self::NEWS, 'commented' => '2026-12-05 10:00:00']);
		}
		DBA::insert('post-user', ['uri-id' => 20920, 'uid' => self::UID, 'owner-id' => self::NEWS, 'author-id' => self::NEWS, 'visible' => 0, 'deleted' => 0]);
		DBA::insert('post-thread-user', ['uri-id' => 20920, 'uid' => self::UID, 'owner-id' => self::NEWS, 'author-id' => self::NEWS, 'commented' => '2026-12-05 10:00:00']);

		$uriIds = $this->dice->create(OwnerThreads::class)->getThreadIdsByComment(self::UID, [self::NEWS], 0, 10);

		// 20911 is not visible either, 20910 is the newest visible thread of the fixture
		self::assertSame([20921, 20910], $uriIds);
	}

	public function testPostsAreKeyedByUriId(): void
	{
		$posts = $this->dice->create(OwnerThreads::class)->getPosts(self::UID, [20913, 20910], ['title', 'owner-id']);

		self::assertEqualsCanonicalizing([20910, 20913], array_keys($posts));
		self::assertSame('Entry 20913', $posts[20913]['title']);
		self::assertSame(self::PODCAST, (int) $posts[20913]['owner-id']);
	}
}
