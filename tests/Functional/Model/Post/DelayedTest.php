<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model\Post;

use Friendica\Core\Worker;
use Friendica\Database\DBA;
use Friendica\Model\Item;
use Friendica\Model\Post\Delayed;
use Friendica\Test\FixtureTestCase;

class DelayedTest extends FixtureTestCase
{
	// Users from api.fixture.php
	private const UID       = 1042;
	private const OTHER_UID = 1043;

	private function addScheduledPost(int $preparation_mode, int $gravity = Item::GRAVITY_PARENT): int
	{
		$item = [
			'uid'     => self::UID,
			'uri'     => 'https://friendica.local/objects/delayed-' . $preparation_mode . '-' . $gravity,
			'gravity' => $gravity,
			'body'    => 'Scheduled body',
		];

		$id = Delayed::add($item['uri'], $item, Worker::PRIORITY_HIGH, $preparation_mode, '2099-01-01 10:00:00');
		self::assertGreaterThan(0, $id);

		return $id;
	}

	public function testOwnerCanEditComposerPost(): void
	{
		$id = $this->addScheduledPost(Delayed::PREPARED_NO_HOOK);

		$parameters = Delayed::getEditableForUser($id, self::UID);

		self::assertSame('Scheduled body', $parameters['item']['body']);
		self::assertSame('2099-01-01 10:00:00', $parameters['parameters']['delayed']);
	}

	public function testOtherUserCannotEdit(): void
	{
		$id = $this->addScheduledPost(Delayed::PREPARED_NO_HOOK);

		self::assertSame([], Delayed::getEditableForUser($id, self::OTHER_UID));
	}

	public function testApiPostIsNotEditable(): void
	{
		$id = $this->addScheduledPost(Delayed::PREPARED);

		self::assertSame([], Delayed::getEditableForUser($id, self::UID));
	}

	public function testCommentIsNotEditable(): void
	{
		$id = $this->addScheduledPost(Delayed::PREPARED_NO_HOOK, Item::GRAVITY_COMMENT);

		self::assertSame([], Delayed::getEditableForUser($id, self::UID));
	}

	public function testDeletedPostIsNotEditable(): void
	{
		$id  = $this->addScheduledPost(Delayed::PREPARED_NO_HOOK);
		$wid = DBA::selectFirst('delayed-post', ['wid'], ['id' => $id])['wid'];

		Delayed::deleteById($id);

		self::assertSame([], Delayed::getEditableForUser($id, self::UID));
		self::assertFalse(DBA::exists('workerqueue', ['id' => $wid]));
	}
}
