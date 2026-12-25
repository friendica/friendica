<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\Feed;

use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

/**
 * Seen handling of the feed posts, like it is done by feeds/seen/{id}
 */
class FeedManagerTest extends FixtureTestCase
{
	private const UID = 1042;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../../Fixtures/media-type/fixture.php', DI::dba());
		$this->loadFixture(__DIR__ . '/../../../Fixtures/feeds/fixture.php', DI::dba());
	}

	private function isUnseen(int $postUserId): bool
	{
		return (bool) DI::dba()->selectFirst('post-user', ['unseen'], ['id' => $postUserId])['unseen'];
	}

	public function testPostOfAFeedIsMarkedAsSeen(): void
	{
		$this->dice->create(FeedManager::class)->markPostSeen(self::UID, 20910);

		self::assertFalse($this->isUnseen(1591));
	}

	public function testOtherPostsOfTheFeedsStayUnseen(): void
	{
		$this->dice->create(FeedManager::class)->markPostSeen(self::UID, 20910);

		self::assertTrue($this->isUnseen(1592));
		self::assertTrue($this->isUnseen(1594));
	}

	public function testPostOfAnotherOwnerIsntMarkedAsSeen(): void
	{
		// Thread 20001 of the API fixture is owned by the self contact, which is no feed
		$this->dice->create(FeedManager::class)->markPostSeen(self::UID, 20001);

		self::assertTrue($this->isUnseen(1501));
	}

	public function testNewPostsAreCountedPerFeed(): void
	{
		$stats = $this->dice->create(FeedManager::class)->getFeedStats(self::UID, [3901, 3903]);

		self::assertSame(1, $stats[3903]['new'] ?? null);
		self::assertSame(2, $stats[3903]['posts'] ?? null);
	}
}
