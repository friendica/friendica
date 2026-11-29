<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\src\Model;

use Friendica\DI;
use Friendica\Model\Contact\User;
use Friendica\Model\Post;
use Friendica\Test\FixtureTestCase;

class PostBlockedThreadTest extends FixtureTestCase
{
	private const UID = 1042;

	// Public contact of the fixture that is the author and owner of the thread 20003
	private const STARTER = 3043;

	// The thread of the starter
	private const THREAD = 20003;

	// The posts of the user in the thread 20003
	private const THREAD_POSTS = [20003];

	protected function setUp(): void
	{
		parent::setUp();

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
