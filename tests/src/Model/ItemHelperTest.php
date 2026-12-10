<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\src\Model;

use Friendica\Domain\Contact\Protocol;
use Friendica\DI;
use Friendica\Domain\Contact\UserContact as User;
use Friendica\Domain\Post\ItemHelper;
use Friendica\Base\Activity\Activity;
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
		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(20003, 20003));

		self::assertEquals(20003, $parent['uri-id']);
	}

	public function testReplyToCommentIsAcceptedWhenNotBlocked(): void
	{
		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(20002, 20001));

		self::assertEquals(20001, $parent['uri-id']);
	}

	public function testCommentIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(20003, 20003)));
	}

	public function testReplyToCommentIsRejectedWhenBlockedByThreadAuthor(): void
	{
		// The fixture has no comments in threads of other contacts, so the thread 20001 is handed over to the thread starter
		DI::dba()->update('post-user', ['author-id' => self::STARTER, 'owner-id' => self::STARTER], ['id' => 1501]);
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(20004, 20001)));
	}

	public function testLikeIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(20003, 20003, Activity::LIKE)));
	}

	public function testCommentIsRejectedWhenBlockedByThreadOwner(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(20006, 20006)));
	}

	public function testCommentIsAcceptedWhenBlockedByCommenterOnly(): void
	{
		$this->block(self::OTHER);

		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(20004, 20001));

		self::assertEquals(20001, $parent['uri-id']);
	}

	public function testTechnicalActivitiesAreAcceptedWhenBlocked(): void
	{
		$this->block(self::STARTER);

		foreach ([Activity::VIEW, Activity::READ] as $verb) {
			$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(20003, 20003, $verb));
			self::assertEquals(20003, $parent['uri-id'] ?? null, $verb);
		}
	}

	public function testFollowIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(20003, 20003, Activity::FOLLOW)));
	}

	public function testReceivedCommentIsAcceptedWhenBlocked(): void
	{
		$this->block(self::STARTER);

		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(20003, 20003, Activity::POST, false));

		self::assertEquals(20003, $parent['uri-id']);
	}
}
