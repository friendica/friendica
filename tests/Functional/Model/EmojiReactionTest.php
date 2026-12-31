<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Post\Counts;
use Friendica\Test\FixtureTestCase;

/**
 * The collation of the "body" field treats different emojis as equal, so these tests need a real database.
 */
class EmojiReactionTest extends FixtureTestCase
{
	// post-user 1 of user 1042 in api.fixture.php
	private const UID     = 1042;
	private const ITEM_ID = 1501;
	private const URI_ID  = 20001;

	private function getReactions(): array
	{
		return array_column(Counts::getReactions(self::URI_ID, self::UID), 'count', 'name');
	}

	private function getStoredCount(string $reaction): ?int
	{
		$counts = DBA::selectFirst('post-counts', ['count'], ['uri-id' => self::URI_ID, 'reaction' => $reaction]);
		return DBA::isResult($counts) ? (int) $counts['count'] : null;
	}

	public function testPrivateReactionKeepsCountEntry(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, '<3043>', null, null, null, '🔥'));
		self::assertSame(0, $this->getStoredCount('🔥'));

		self::assertTrue(Item::performActivity(self::ITEM_ID, 'unreact', self::UID, null, null, null, null, '🔥'));
		self::assertNull($this->getStoredCount('🔥'));
	}

	public function testPrivateReactionIsOnlyListedWithAnOwnCopy(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, '<3043>', null, null, null, '🔥'));

		self::assertSame(['🔥' => 1], $this->getReactions());
		self::assertSame([], Counts::getReactions(self::URI_ID, 0));
	}

	public function testDifferentEmojisAreDistinct(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '🔥'));
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '😂'));

		self::assertSame(['🔥' => 1, '😂' => 1], $this->getReactions());
	}

	public function testUnreactKeepsOtherEmojis(): void
	{
		Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '🔥');
		Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '😂');

		Item::performActivity(self::ITEM_ID, 'unreact', self::UID, null, null, null, null, '🔥');
		self::assertSame(['😂' => 1], $this->getReactions());

		// Removing an emoji that was never used must not remove anything
		Item::performActivity(self::ITEM_ID, 'unreact', self::UID, null, null, null, null, '🎉');
		self::assertSame(['😂' => 1], $this->getReactions());
	}

	public function testReactionIsNotFavourite(): void
	{
		Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '👍');

		self::assertTrue(Post::exists(['thr-parent-id' => self::URI_ID, 'author-id' => 3048, 'gravity' => Item::GRAVITY_ACTIVITY, 'deleted' => false]));

		$status = DI::mstdnStatus()->createFromUriId(self::URI_ID, self::UID, false)->toArray();
		self::assertFalse($status['favourited']);
		self::assertSame(0, $status['favourites_count']);
	}
}
