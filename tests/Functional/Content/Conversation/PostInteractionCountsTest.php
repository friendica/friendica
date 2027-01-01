<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Content\Conversation;

use Friendica\Content\Conversation\PostInteractionCounts;
use Friendica\Content\Conversation\PostInteractions;
use Friendica\Database\DBA;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class PostInteractionCountsTest extends FixtureTestCase
{
	// post-user 1 of user 1042 in api.fixture.php
	private const UID           = 1042;
	private const ITEM_ID       = 1501;
	private const URI_ID        = 20001;
	private const OTHER_CONTACT = 3043;

	private PostInteractionCounts $counts;

	protected function setUp(): void
	{
		parent::setUp();

		$this->counts = $this->dice->create(PostInteractionCounts::class);
	}

	/**
	 * Adds the same public reaction of another contact, with its own emoji
	 */
	private function copyReaction(string $emoji): void
	{
		$reaction = DBA::selectFirst('post-user', [], ['thr-parent-id' => self::URI_ID, 'gravity' => Item::GRAVITY_ACTIVITY, 'uid' => 0]);
		$post     = DBA::selectFirst('post', [], ['uri-id' => $reaction['uri-id']]);

		DBA::insert('item-uri', ['uri' => 'https://friendica.local/objects/' . uniqid('', true)]);
		$author = ['uri-id' => DBA::lastInsertId(), 'author-id' => self::OTHER_CONTACT, 'owner-id' => self::OTHER_CONTACT];

		unset($reaction['id']);
		DBA::insert('post', $author + $post);
		DBA::insert('post-user', $author + $reaction);
		DBA::insert('post-content', ['uri-id' => $author['uri-id'], 'body' => $emoji]);

		Post\Counts::updateForPost(self::URI_ID, self::URI_ID);
	}

	/**
	 * Lets a new public contact quote the post
	 */
	private function quotePost(string $name): void
	{
		$url = 'https://friendica.local/profile/' . uniqid('', true);
		DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => $url, 'name' => $name, 'blocked' => false]);
		$contactId = DBA::lastInsertId();

		DBA::insert('item-uri', ['uri' => 'https://friendica.local/objects/' . uniqid('', true)]);
		$uriId = DBA::lastInsertId();

		DBA::insert('post', ['uri-id' => $uriId, 'parent-uri-id' => $uriId, 'thr-parent-id' => $uriId, 'author-id' => $contactId, 'owner-id' => $contactId, 'private' => Item::PUBLIC]);
		DBA::insert('post-quote', ['uri-id' => $uriId, 'quote-uri-id' => self::URI_ID]);
	}

	public function testPostWithoutInteractionsHasNoCounts(): void
	{
		self::assertSame(['reshares' => 0, 'likes' => 0, 'dislikes' => 0], $this->counts->getTotals(self::URI_ID, self::URI_ID, self::UID));
		self::assertSame([], $this->counts->getEmojis([self::URI_ID], self::UID));
		self::assertSame([], $this->counts->getQuoteShares([self::URI_ID], self::UID));
	}

	public function testPublicLikeIsCountedForEveryViewer(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'like', self::UID));

		self::assertSame(1, $this->counts->getTotals(self::URI_ID, self::URI_ID, self::UID)['likes']);
		self::assertSame(1, $this->counts->getTotals(self::URI_ID, self::URI_ID, 0)['likes']);
	}

	public function testPublicReactionIsMarkedAsOwnForTheAuthor(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '🔥'));

		$own = $this->counts->getEmojis([self::URI_ID], self::UID)[self::URI_ID]['🔥'];
		self::assertSame(1, $own['total']);
		self::assertTrue($own['self']);

		$other = $this->counts->getEmojis([self::URI_ID], 0)[self::URI_ID]['🔥'];
		self::assertSame(1, $other['total']);
		self::assertFalse($other['self']);
	}

	public function testPrivateReactionIsAddedForItsAuthor(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, '<3043>', null, null, null, '🔥'));

		$own = $this->counts->getEmojis([self::URI_ID], self::UID)[self::URI_ID]['🔥'] ?? null;
		self::assertNotNull($own);
		self::assertSame(1, $own['total']);
		self::assertTrue($own['self']);
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function dataPrivateActivities(): array
	{
		return [
			'like'    => ['like', PostInteractions::LIKES],
			'dislike' => ['dislike', PostInteractions::DISLIKES],
			'reshare' => ['announce', PostInteractions::RESHARES],
		];
	}

	#[DataProvider('dataPrivateActivities')]
	public function testPrivateActivityIsOnlyVisibleWithAnOwnCopy(string $verb, string $type): void
	{
		$interactions = $this->dice->create(PostInteractions::class);

		self::assertTrue(Item::performActivity(self::ITEM_ID, $verb, self::UID, '<3043>'));

		// Without the private public copy the test would not check anything
		self::assertTrue(Post::exists(['thr-parent-id' => self::URI_ID, 'gravity' => Item::GRAVITY_ACTIVITY, 'uid' => 0, 'private' => Item::PRIVATE]));

		self::assertSame(1, $this->counts->getTotals(self::URI_ID, self::URI_ID, self::UID)[$type]);
		self::assertCount(1, $interactions->getActorIds($type, self::URI_ID, self::UID, 0, 10));

		// Guests and users without an own copy
		foreach ([0, self::UID + 1] as $viewer) {
			self::assertSame(0, $this->counts->getTotals(self::URI_ID, self::URI_ID, $viewer)[$type]);
			self::assertSame([], $interactions->getActorIds($type, self::URI_ID, $viewer, 0, 10));
		}
	}

	public function testRestrictingToTargetPostsLeavesOtherPostsOut(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '🔥'));

		self::assertSame([], $this->counts->getEmojis([self::URI_ID], self::UID, [20002]));
		self::assertArrayHasKey('🔥', $this->counts->getEmojis([self::URI_ID], self::UID, [self::URI_ID])[self::URI_ID]);
	}

	public function testDifferentEmojisAreCountedSeparately(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '🔥'));
		$this->copyReaction('🎉');

		$emojis = $this->counts->getEmojis([self::URI_ID], self::UID)[self::URI_ID];
		self::assertSame(1, $emojis['🔥']['total']);
		self::assertSame(1, $emojis['🎉']['total']);
		self::assertNotSame($emojis['🔥']['title'], $emojis['🎉']['title']);
	}

	public function testReactionListsTheNamesOfItsAuthors(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'react', self::UID, null, null, null, null, '🔥'));
		$this->copyReaction('🔥');

		$emoji = $this->counts->getEmojis([self::URI_ID], self::UID)[self::URI_ID]['🔥'];
		self::assertSame(2, $emoji['total']);
		self::assertCount(2, $emoji['title']);
	}

	public function testQuoteSharesListTheNamesOfTheQuotingContacts(): void
	{
		$this->quotePost('Zoë 🎉');
		$this->quotePost("Name\x1Fwith separator");

		$quotes = $this->counts->getQuoteShares([self::URI_ID], self::UID)[self::URI_ID];
		self::assertSame(2, $quotes['total']);
		self::assertEqualsCanonicalizing(['Zoë 🎉', 'Name with separator'], $quotes['title']);
	}

	public function testQuoteSharesListAtMostFiftyNames(): void
	{
		for ($i = 1; $i <= 51; $i++) {
			$this->quotePost('Contact ' . $i);
		}

		$quotes = $this->counts->getQuoteShares([self::URI_ID], self::UID)[self::URI_ID];
		self::assertSame(51, $quotes['total']);
		self::assertCount(50, $quotes['title']);
	}
}
