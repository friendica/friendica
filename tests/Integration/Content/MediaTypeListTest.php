<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content;

use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\Delivery\Content\VideoManager;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

/**
 * Feeds that publish videos are listed as video channels and not as feeds
 */
class MediaTypeListTest extends FixtureTestCase
{
	private const UID = 1042;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../Fixtures/media-type/fixture.php', DI::dba());
	}

	public function testVideoChannelsContainVideoFeeds(): void
	{
		$manager = $this->dice->create(VideoManager::class);
		$pids    = array_map(intval(...), array_column($manager->getList(self::UID), 'pid'));

		self::assertContains(3909, $pids);
		self::assertContains(3905, $pids);
		self::assertContains(3907, $pids);
		self::assertNotContains(3901, $pids);
		self::assertNotContains(3903, $pids);
		self::assertNotContains(3911, $pids);

		self::assertTrue($manager->isSubscribed(self::UID, 3907));
	}

	public function testFeedsDontContainVideoFeeds(): void
	{
		$manager = $this->dice->create(FeedManager::class);
		$pids    = array_map(intval(...), array_column($manager->getList(self::UID), 'pid'));

		self::assertContains(3901, $pids);
		self::assertContains(3903, $pids);
		self::assertNotContains(3905, $pids);
		self::assertNotContains(3907, $pids);

		self::assertSame([], $manager->getFeed(self::UID, 3905));
	}
}
