<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\src\Model;

use Friendica\Core\Protocol;
use Friendica\DI;
use Friendica\Model\Contact\User;
use Friendica\Model\ItemHelper;
use Friendica\Protocol\Activity;
use Friendica\Test\ApiTestCase;
use Friendica\Test\FixtureTestCase;

class ItemHelperTest extends FixtureTestCase
{
	private const UID = ApiTestCase::SELF_USER['id'];

	// Public contact of the fixture user
	private const SELF_AUTHOR = 48;

	// Public contact of the fixture that is the author and owner of the thread 1 and the owner of the thread 6
	private const STARTER = 43;

	// Public contact of the fixture that is the author of the thread 6 and of the comment 4 in thread 1
	private const OTHER = 45;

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
		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(1, 1));

		self::assertEquals(1, $parent['uri-id']);
	}

	public function testReplyToCommentIsAcceptedWhenNotBlocked(): void
	{
		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(2, 1));

		self::assertEquals(1, $parent['uri-id']);
	}

	public function testCommentIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(1, 1)));
	}

	public function testReplyToCommentIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(4, 1)));
	}

	public function testLikeIsRejectedWhenBlockedByThreadAuthor(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(1, 1, Activity::LIKE)));
	}

	public function testCommentIsRejectedWhenBlockedByThreadOwner(): void
	{
		$this->block(self::STARTER);

		self::assertSame([], $this->getItemHelper()->getTopLevelParent($this->getItem(6, 6)));
	}

	public function testCommentIsAcceptedWhenBlockedByCommenterOnly(): void
	{
		$this->block(self::OTHER);

		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(1, 1));

		self::assertEquals(1, $parent['uri-id']);
	}

	public function testTechnicalActivitiesAreAcceptedWhenBlocked(): void
	{
		$this->block(self::STARTER);

		foreach ([Activity::VIEW, Activity::READ, Activity::FOLLOW] as $verb) {
			$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(1, 1, $verb));
			self::assertEquals(1, $parent['uri-id'] ?? null, $verb);
		}
	}

	public function testReceivedCommentIsAcceptedWhenBlocked(): void
	{
		$this->block(self::STARTER);

		$parent = $this->getItemHelper()->getTopLevelParent($this->getItem(1, 1, Activity::POST, false));

		self::assertEquals(1, $parent['uri-id']);
	}
}
