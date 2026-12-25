<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Module\Notifications;

use Friendica\DI;
use Friendica\Feature\Notification\UserNotification;
use Friendica\Domain\Post\Verb;
use Friendica\Delivery\Module\Notifications\Stream;
use Friendica\Base\Activity\Activity;
use Friendica\Test\FixtureTestCase;

class StreamTest extends FixtureTestCase
{
	private const UID = 1042;

	// Public contacts of the fixture
	private const ACTOR_1 = 3043;
	private const ACTOR_2 = 3045;
	private const ACTOR_3 = 3047;

	/**
	 * Adds a notification and returns its id
	 */
	private function addNotification(string $verb, int $type, int $actorId, ?int $targetUriId, array $fields = []): int
	{
		DI::dba()->insert('notification', array_merge([
			'uid'           => self::UID,
			'vid'           => Verb::getID($verb),
			'type'          => $type,
			'actor-id'      => $actorId,
			'target-uri-id' => $targetUriId,
			'parent-uri-id' => $targetUriId,
			'created'       => '2026-10-01 12:00:00',
		], $fields));

		return DI::dba()->lastInsertId();
	}

	/**
	 * The ids of the notifications that are selected with the condition of the stream
	 *
	 * @return int[]
	 */
	private function getIds(?int $afterId = null, int $uid = self::UID): array
	{
		$stream = (new \ReflectionClass(Stream::class))->newInstanceWithoutConstructor();
		$method = new \ReflectionMethod(Stream::class, 'getCondition');

		$notifications = DI::notification()->selectByBoundaries(
			$method->invoke($stream, $uid, $afterId),
			['order' => ['id' => true]],
			null,
			null,
			100,
		);

		$ids = array_map(fn ($notification) => $notification->id, $notifications->getArrayCopy());
		sort($ids);

		return $ids;
	}

	public function testRenderableTypesAreSelected(): void
	{
		$expected = [
			$this->addNotification(Activity::POST, UserNotification::TYPE_EXPLICIT_TAGGED, self::ACTOR_1, 20001),
			$this->addNotification(Activity::POST, UserNotification::TYPE_IMPLICIT_TAGGED, self::ACTOR_1, 20002),
			$this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20003),
			$this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_THREAD_COMMENT, self::ACTOR_1, 20004),
			$this->addNotification(Activity::POST, UserNotification::TYPE_THREAD_COMMENT, self::ACTOR_1, 20005),
			$this->addNotification(Activity::POST, UserNotification::TYPE_SHARED, self::ACTOR_2, 20001),
			$this->addNotification(Activity::LIKE, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_2, 20002),
			$this->addNotification(Activity::ANNOUNCE, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_2, 20003),
			$this->addNotification(Activity::FOLLOW, UserNotification::TYPE_NONE, self::ACTOR_3, null),
		];
		sort($expected);

		self::assertSame($expected, $this->getIds());
	}

	public function testTypesWithoutRepresentationAreNotSelected(): void
	{
		$this->addNotification(Activity::POST, UserNotification::TYPE_COMMENT_PARTICIPATION, self::ACTOR_1, 20001);
		$this->addNotification(Activity::POST, UserNotification::TYPE_ACTIVITY_PARTICIPATION, self::ACTOR_1, 20002);
		$this->addNotification(Activity::POST, UserNotification::TYPE_FOLLOW, self::ACTOR_1, 20003);
		$this->addNotification(Activity::POST, UserNotification::TYPE_QUOTED, self::ACTOR_1, 20004);
		// Without the follow verb a notification without a type has nothing to show
		$this->addNotification(Activity::POST, UserNotification::TYPE_NONE, self::ACTOR_1, 20005);

		self::assertSame([], $this->getIds());
	}

	public function testDismissedNotificationsAreNotSelected(): void
	{
		$this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20001, ['dismissed' => true]);
		$shown = $this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20002);

		self::assertSame([$shown], $this->getIds());
	}

	public function testNotificationsOfOtherUsersAreNotSelected(): void
	{
		$shown = $this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20001);

		self::assertSame([$shown], $this->getIds());
		self::assertSame([], $this->getIds(null, 1043));
	}

	public function testNotificationsOfBlockedActorsAreNotSelected(): void
	{
		DI::dba()->insert('user-contact', ['cid' => self::ACTOR_1, 'uid' => self::UID, 'blocked' => true]);
		DI::dba()->insert('user-contact', ['cid' => self::ACTOR_2, 'uid' => self::UID, 'is-blocked' => true]);

		$this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20001);
		$this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_2, 20002);
		$shown = $this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_3, 20003);

		self::assertSame([$shown], $this->getIds());
	}

	public function testOnlyNewerNotificationsAreSelectedAfterAnId(): void
	{
		$old    = $this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20001);
		$newer  = $this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20002);
		$newest = $this->addNotification(Activity::POST, UserNotification::TYPE_DIRECT_COMMENT, self::ACTOR_1, 20003);

		self::assertSame([$old, $newer, $newest], $this->getIds());
		self::assertSame([$newer, $newest], $this->getIds($old));
		self::assertSame([], $this->getIds($newest));
	}
}
