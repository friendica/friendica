<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Item;

use Friendica\Base\Queue\Worker;
use Friendica\DI;
use Friendica\Base\Event\InsertPostLocalEndEvent;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;
use Friendica\Feature\Schedule\Delayed;

final class TagCloudCacheTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	private const UID       = 1042;
	private const POST_ID   = 1501;
	private const CACHE_KEY = Tag::TAG_CLOUD_CACHE_KEY . self::UID;
	private const CACHED    = [['friendica', 0.0, 1]];

	protected function setUp(): void
	{
		parent::setUp();

		DI::cache()->set(self::CACHE_KEY, self::CACHED);
	}

	public function testNewWallPostClearsTheTagCloud(): void
	{
		self::assertGreaterThan(0, Item::insert(['uid' => self::UID, 'body' => 'A post with a #inserttest'], Worker::PRIORITY_HIGH));

		self::assertNull(DI::cache()->get(self::CACHE_KEY));
	}

	public function testEditedWallPostClearsTheTagCloud(): void
	{
		Item::update(['body' => 'A post with a #updatetest'], ['id' => self::POST_ID]);

		self::assertNull(DI::cache()->get(self::CACHE_KEY));
	}

	public function testUpdateWithoutBodyKeepsTheTagCloud(): void
	{
		Item::update(['unseen' => false], ['id' => self::POST_ID]);

		self::assertSame(self::CACHED, DI::cache()->get(self::CACHE_KEY));
	}

	public function testDelayedPostClearsTheTagCloudAfterItsTagsAreStored(): void
	{
		// The event is dispatched before the tags are stored, like a profile view in between it fills the cache again
		$filled = false;
		$this->listenTo(InsertPostLocalEndEvent::NAME, function () use (&$filled): void {
			$filled = DI::cache()->set(self::CACHE_KEY, self::CACHED);
		});

		$id = Delayed::publish(['uid' => self::UID, 'body' => 'A mirrored post'], Worker::PRIORITY_MEDIUM, ['delayedtest']);

		self::assertTrue($filled);
		self::assertContains('delayedtest', array_column(Tag::getByURIId(Post::selectFirst(['uri-id'], ['id' => $id])['uri-id'], [Tag::HASHTAG]), 'name'));
		self::assertNull(DI::cache()->get(self::CACHE_KEY));
	}
}
