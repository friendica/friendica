<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Content\Conversation;

use Friendica\Content\Conversation\ConversationDataProvider;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Verb;
use Friendica\Protocol\Activity;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The thread has two public comments of "othercontact" and one private comment of "friendcontact" to the owner.
 */
class CommentNamesTest extends FixtureTestCase
{
	private const ANONYMOUS = 0;
	private const OWNER     = 1042;
	private const OTHER     = 1043;

	private const OTHER_CONTACT  = 3043;
	private const FRIEND_CONTACT = 3045;

	private const THREAD          = 20001;
	private const PRIVATE_COMMENT = 20004;

	private const OTHER_NAME  = 'Public Commenter';
	private const FRIEND_NAME = 'Private Commenter';

	private ConversationDataProvider $provider;

	protected function setUp(): void
	{
		parent::setUp();

		$user = DBA::selectFirst('user', [], ['uid' => self::OWNER]);
		DBA::insert('user', array_merge($user, ['uid' => self::OTHER, 'username' => 'Other contact', 'nickname' => 'othercontact', 'guid' => '43']));
		$self = DBA::selectFirst('contact', [], ['id' => self::OTHER_CONTACT]);
		unset($self['id']);
		DBA::insert('contact', array_merge($self, ['uid' => self::OTHER, 'self' => true]));

		DBA::update('contact', ['name' => self::OTHER_NAME], ['id' => self::OTHER_CONTACT]);
		DBA::update('contact', ['name' => self::FRIEND_NAME], ['id' => self::FRIEND_CONTACT]);

		DBA::update('post', ['private' => Item::PRIVATE], ['uri-id' => self::PRIVATE_COMMENT]);
		DBA::update('post-user', ['private' => Item::PRIVATE], ['uri-id' => self::PRIVATE_COMMENT]);
		foreach ([0, self::OWNER] as $uid) {
			self::assertTrue(Post::exists(['uri-id' => self::PRIVATE_COMMENT, 'uid' => $uid, 'private' => Item::PRIVATE, 'global' => true]));
		}

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		$this->provider = $this->dice->create(ConversationDataProvider::class);
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function dataUsersWithoutCopy(): array
	{
		return [
			'anonymous'  => [self::ANONYMOUS],
			'other user' => [self::OTHER],
		];
	}

	#[DataProvider('dataUsersWithoutCopy')]
	public function testPrivateCommentIsNotCountedWithoutOwnCopy(int $viewer): void
	{
		foreach ($this->getEmojis(Activity::POST, $viewer) as $comments) {
			self::assertSame(2, $comments['total']);
			self::assertStringContainsString(self::OTHER_NAME, $comments['title']);
			self::assertStringNotContainsString(self::FRIEND_NAME, $comments['title']);
		}
	}

	public function testPrivateCommentIsCountedForRecipient(): void
	{
		foreach ($this->getEmojis(Activity::POST, self::OWNER) as $comments) {
			self::assertSame(3, $comments['total']);
			self::assertStringContainsString(self::OTHER_NAME, $comments['title']);
			self::assertStringContainsString(self::FRIEND_NAME, $comments['title']);
		}
	}

	/**
	 * Mastodon likes have no audience, so they are stored as private
	 */
	#[DataProvider('dataUsersWithoutCopy')]
	public function testPrivateLikeIsCountedForEveryone(int $viewer): void
	{
		$this->addPrivateLike(0, true);

		foreach ($this->getEmojis(Activity::LIKE, $viewer) as $likes) {
			self::assertSame(1, $likes['total']);
			self::assertStringContainsString(self::FRIEND_NAME, $likes['title']);
		}
	}

	public function testLikeWithoutSharedCopyIsCountedForItsUser(): void
	{
		$this->addPrivateLike(self::OWNER, false);

		foreach ($this->getEmojis(Activity::LIKE, self::OWNER) as $likes) {
			self::assertSame(1, $likes['total']);
			self::assertStringContainsString(self::FRIEND_NAME, $likes['title']);
		}
	}

	private function addPrivateLike(int $uid, bool $global): void
	{
		DBA::insert('item-uri', ['uri' => 'https://friendica.local/objects/like']);
		$like = [
			'uri-id'        => DBA::lastInsertId(),
			'parent-uri-id' => self::THREAD,
			'thr-parent-id' => self::THREAD,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'network'       => Protocol::ACTIVITYPUB,
			'owner-id'      => self::FRIEND_CONTACT,
			'author-id'     => self::FRIEND_CONTACT,
			'causer-id'     => self::FRIEND_CONTACT,
			'vid'           => Verb::getID(Activity::LIKE),
			'private'       => Item::PRIVATE,
			'global'        => $global,
		];
		DBA::insert('post', $like);
		DBA::insert('post-user', $like + ['uid' => $uid, 'contact-id' => self::FRIEND_CONTACT]);
	}

	/**
	 * @return array{flat: array{total: int, title: string}, thread: array{total: int, title: string}}
	 */
	private function getEmojis(string $verb, int $viewer): array
	{
		Post\Counts::updateForPost(self::THREAD, self::THREAD);

		$item = $this->provider->fetchItemByUriId(self::THREAD, $viewer);

		return [
			'flat'   => $this->provider->getFlatTemplateData([$item], $viewer, false)[0]['emojis'][$verb],
			'thread' => $this->provider->getRootTemplateDataFromItem($item, $viewer)['emojis'][$verb],
		];
	}
}
