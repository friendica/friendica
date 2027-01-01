<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model;

use Friendica\DI;
use Friendica\Model\Contact\User;
use Friendica\Model\Post;
use Friendica\Test\FixtureTestCase;

class PostTest extends FixtureTestCase
{
	private const UID = 1042;

	// Public contact of the fixture user
	private const SELF_AUTHOR = 3048;

	// Public contact of the fixture that is the author and owner of the thread 20003
	private const STARTER = 3043;

	// The thread of the starter
	private const THREAD = 20003;

	// The comment of the user in the thread 20003
	private const OWN_COMMENT = 20002;

	// "post-user" entry of the comment that is moved into the thread
	private const OWN_COMMENT_ID = 1502;

	// The posts of the user in the thread 20003
	private const THREAD_POSTS = [self::OWN_COMMENT, self::THREAD];

	protected function setUp(): void
	{
		parent::setUp();

		// The fixture has no comments of the user in threads of other contacts, so a comment is moved to the thread 20003
		DI::dba()->update('post-user', ['parent-uri-id' => self::THREAD, 'thr-parent-id' => self::THREAD, 'author-id' => self::SELF_AUTHOR, 'causer-id' => self::SELF_AUTHOR], ['id' => self::OWN_COMMENT_ID]);

		User::resetIsBlockedCache();
	}

	private function block(): void
	{
		DI::dba()->insert('user-contact', ['cid' => self::STARTER, 'uid' => self::UID, 'is-blocked' => true]);
		User::resetIsBlockedCache();
	}

	private function setParticipation(bool $mention): void
	{
		DI::dba()->update('post-thread-user', ['mention' => $mention], ['uri-id' => self::THREAD, 'uid' => self::UID]);
	}

	/**
	 * @return int[]
	 */
	private function getThreadPosts(): array
	{
		$posts = Post::toArray(Post::selectForUser(self::UID, ['uri-id'], ['parent-uri-id' => self::THREAD, 'uid' => self::UID]));

		$uriIds = array_map(fn (array $post): int => (int) $post['uri-id'], $posts);
		sort($uriIds);

		return $uriIds;
	}

	private function isThreadVisible(): bool
	{
		return !empty(Post::toArray(Post::selectThreadForUser(self::UID, ['uri-id'], ['uri-id' => self::THREAD, 'uid' => self::UID])));
	}

	public function testThreadIsVisibleWhenNotBlocked(): void
	{
		self::assertTrue($this->isThreadVisible());
		self::assertSame(self::THREAD_POSTS, $this->getThreadPosts());
	}

	public function testThreadIsHiddenWhenBlockedWithoutParticipation(): void
	{
		$this->setParticipation(false);
		$this->block();

		self::assertFalse($this->isThreadVisible());
		self::assertSame([], $this->getThreadPosts());
	}

	public function testThreadIsVisibleWhenBlockedAfterParticipation(): void
	{
		$this->setParticipation(true);
		$this->block();

		self::assertTrue($this->isThreadVisible());
		self::assertSame(self::THREAD_POSTS, $this->getThreadPosts());
	}

	public function testPostsAreHiddenWhenBlockedAndThreadDataIsMissing(): void
	{
		// Without a "post-thread-user" entry the "mention" field of the "post-user-view" is NULL
		DI::dba()->delete('post-thread-user', ['uri-id' => self::THREAD, 'uid' => self::UID]);
		$this->block();

		self::assertSame([], $this->getThreadPosts());
	}
}
