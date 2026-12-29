<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model;

use Friendica\Core\Protocol;
use Friendica\DI;
use Friendica\Model\Contact\User;
use Friendica\Model\ItemHelper;
use Friendica\Protocol\Activity;
use Friendica\Test\FixtureTestCase;

class ItemHelperTest extends FixtureTestCase
{
	private const UID = 1042;

	// Public contact of the fixture user, author and owner of the thread 20001
	private const SELF_AUTHOR = 3048;

	// Public contact of the fixture that is the author and owner of the thread 20003 and the owner of the thread 20006
	private const STARTER = 3043;

	// Public contact of the fixture that is the author of the thread 20006 and of the comment 20004 in thread 20001
	private const OTHER = 3045;

	// The thread of the user and two comments in it, the second one by the other author
	private const OWN_THREAD    = 20001;
	private const COMMENT       = 20002;
	private const OTHER_COMMENT = 20004;

	// "post-user" entry of the thread of the user
	private const OWN_THREAD_ID = 1501;

	// The thread of the starter and the thread of the other author that the starter owns
	private const STARTER_THREAD   = 20003;
	private const FORWARDED_THREAD = 20006;

	protected function setUp(): void
	{
		parent::setUp();

		User::resetIsBlockedCache();
	}

	private function getItemHelper(): ItemHelper
	{
		return new ItemHelper(
			DI::contentItem(),
			DI::activity(),
			DI::logger(),
			DI::dba(),
			DI::postUriGenerator(),
			DI::baseUrl(),
		);
	}

	private function block(int $cid): void
	{
		DI::dba()->insert('user-contact', ['cid' => $cid, 'uid' => self::UID, 'is-blocked' => true]);
		User::resetIsBlockedCache();
	}

	private function getItem(int $thrParentId, int $parentUriId, string $verb = Activity::POST, bool $origin = true): array
	{
		return [
			'uid'           => self::UID,
			'origin'        => $origin,
			'verb'          => $verb,
			'author-id'     => self::SELF_AUTHOR,
			'network'       => Protocol::DFRN,
			'thr-parent-id' => $thrParentId,
			'parent-uri-id' => $parentUriId,
		];
	}

	public function testCommentIsAcceptedWhenNotBlocked(): void
	{
		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(self::STARTER_THREAD, self::STARTER_THREAD));

		self::assertEquals(self::STARTER_THREAD, $parent['uri-id']);
	}

	public function testReplyToCommentIsAcceptedWhenNotBlocked(): void
	{
		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(self::COMMENT, self::OWN_THREAD));

		self::assertEquals(self::OWN_THREAD, $parent['uri-id']);
	}

	public function testCommentIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(self::STARTER_THREAD, self::STARTER_THREAD)));
	}

	public function testReplyToCommentIsRejectedWhenBlockedByThreadAuthor(): void
	{
		// The fixture has no comments in threads of other contacts, so the thread 20001 is handed over to the thread starter
		DI::dba()->update('post-user', ['author-id' => self::STARTER, 'owner-id' => self::STARTER], ['id' => self::OWN_THREAD_ID]);
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(self::OTHER_COMMENT, self::OWN_THREAD)));
	}

	public function testLikeIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(self::STARTER_THREAD, self::STARTER_THREAD, Activity::LIKE)));
	}

	public function testCommentIsRejectedWhenBlockedByThreadOwner(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(self::FORWARDED_THREAD, self::FORWARDED_THREAD)));
	}

	public function testCommentIsAcceptedWhenBlockedByCommenterOnly(): void
	{
		$this->block(self::OTHER);

		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(self::OTHER_COMMENT, self::OWN_THREAD));

		self::assertEquals(self::OWN_THREAD, $parent['uri-id']);
	}

	public function testTechnicalActivitiesAreAcceptedWhenBlocked(): void
	{
		$this->block(self::STARTER);

		foreach ([Activity::VIEW, Activity::READ] as $verb) {
			$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(self::STARTER_THREAD, self::STARTER_THREAD, $verb));
			self::assertEquals(self::STARTER_THREAD, $parent['uri-id'] ?? null, $verb);
		}
	}

	public function testFollowIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(self::STARTER_THREAD, self::STARTER_THREAD, Activity::FOLLOW)));
	}

	public function testReceivedCommentIsAcceptedWhenBlocked(): void
	{
		$this->block(self::STARTER);

		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(self::STARTER_THREAD, self::STARTER_THREAD, Activity::POST, false));

		self::assertEquals(self::STARTER_THREAD, $parent['uri-id']);
	}
}
