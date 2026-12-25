<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Navigation\Notifications\Repository;

use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Database\DBA;
use Friendica\Feature\Notification\UserNotification;
use Friendica\Domain\Post\Verb;
use Friendica\Feature\Notification\Repository\Notification;
use Friendica\Base\Activity\Activity;
use Friendica\Test\FixtureTestCase;

final class NotificationTest extends FixtureTestCase
{
	private const UID       = 1042;
	private const OTHER_UID = 1043;

	// Public contacts of the fixture
	private const ACTOR_1 = 3043;
	private const ACTOR_2 = 3045;
	private const ACTOR_3 = 3047;

	private Notification $notifications;
	private IManagePersonalConfigValues $pconfig;

	protected function setUp(): void
	{
		parent::setUp();

		$this->pconfig       = $this->dice->create(IManagePersonalConfigValues::class);
		$this->notifications = $this->dice->create(Notification::class);
	}

	private function createUriId(?int $id = null): int
	{
		DBA::insert('item-uri', array_filter(['id' => $id, 'uri' => 'https://friendica.local/objects/' . uniqid()]));
		return DBA::lastInsertId();
	}

	/**
	 * Adds a notification and returns its id
	 */
	private function addNotification(int $actorId, ?int $parentUriId, string $verb = Activity::POST, int $type = UserNotification::TYPE_DIRECT_COMMENT, bool $seen = false, int $uid = self::UID): int
	{
		DBA::insert('notification', [
			'uid'           => $uid,
			'vid'           => Verb::getID($verb),
			'type'          => $type,
			'actor-id'      => $actorId,
			'target-uri-id' => $parentUriId ? $this->createUriId() : null,
			'parent-uri-id' => $parentUriId,
			'created'       => '2026-12-01 12:00:00',
			'seen'          => $seen,
		]);

		return DBA::lastInsertId();
	}

	/**
	 * The ids of the digest in the order they are returned
	 *
	 * @return int[]
	 */
	private function getDigestIds(): array
	{
		return array_map(fn ($notification) => $notification->id, $this->notifications->selectDigestForUser(self::UID)->getArrayCopy());
	}

	public function testOnlyTheNewestNotificationOfAThreadIsReturned(): void
	{
		$thread1 = $this->createUriId();
		$thread2 = $this->createUriId();

		$this->addNotification(self::ACTOR_1, $thread1);
		$newest2 = $this->addNotification(self::ACTOR_2, $thread2);
		$newest1 = $this->addNotification(self::ACTOR_3, $thread1);

		self::assertSame([$newest1, $newest2], $this->getDigestIds());
	}

	public function testNotificationsWithoutParentAreGroupedByActor(): void
	{
		$this->addNotification(self::ACTOR_1, null, Activity::FOLLOW, UserNotification::TYPE_NONE);
		$newest2 = $this->addNotification(self::ACTOR_2, null, Activity::FOLLOW, UserNotification::TYPE_NONE);
		$newest1 = $this->addNotification(self::ACTOR_1, null, Activity::FOLLOW, UserNotification::TYPE_NONE);

		self::assertSame([$newest1, $newest2], $this->getDigestIds());
	}

	public function testThreadAndActorWithTheSameIdAreKeptApart(): void
	{
		$thread = $this->createUriId(self::ACTOR_1);

		$follow  = $this->addNotification(self::ACTOR_1, null, Activity::FOLLOW, UserNotification::TYPE_NONE);
		$comment = $this->addNotification(self::ACTOR_2, $thread);

		self::assertSame([$comment, $follow], $this->getDigestIds());
	}

	public function testUnseenNotificationsComeFirst(): void
	{
		$unseen = $this->addNotification(self::ACTOR_1, $this->createUriId());
		$seen   = $this->addNotification(self::ACTOR_2, $this->createUriId(), seen: true);

		self::assertSame([$unseen, $seen], $this->getDigestIds());
	}

	public function testThreadIsReturnedOnceWhenTheNewestNotificationIsSeen(): void
	{
		$thread = $this->createUriId();

		$this->addNotification(self::ACTOR_1, $thread);
		$newest = $this->addNotification(self::ACTOR_2, $thread, seen: true);

		self::assertSame([$newest], $this->getDigestIds());
	}

	public function testUnseenNotificationsAreReturnedBeyondFiftySeenOnes(): void
	{
		$unseen = $this->addNotification(self::ACTOR_1, $this->createUriId());
		for ($i = 0; $i < 50; $i++) {
			$this->addNotification(self::ACTOR_2, $this->createUriId(), seen: true);
		}

		$ids = $this->getDigestIds();

		self::assertCount(50, $ids);
		self::assertSame($unseen, $ids[0]);
	}

	public function testNotificationsOfOtherUsersDoNotHideTheThread(): void
	{
		DBA::insert('user', ['uid' => self::OTHER_UID, 'nickname' => 'other']);

		$thread = $this->createUriId();

		$own = $this->addNotification(self::ACTOR_1, $thread);
		$this->addNotification(self::ACTOR_2, $thread, uid: self::OTHER_UID);

		self::assertSame([$own], $this->getDigestIds());
	}

	public function testNotificationsWithoutParentOnlyHideOlderOnesOfTheSameUserWithoutParent(): void
	{
		DBA::insert('user', ['uid' => self::OTHER_UID, 'nickname' => 'other']);

		$comment = $this->addNotification(self::ACTOR_1, $this->createUriId());
		$follow  = $this->addNotification(self::ACTOR_1, null, Activity::FOLLOW, UserNotification::TYPE_NONE);
		$this->addNotification(self::ACTOR_1, null, Activity::FOLLOW, UserNotification::TYPE_NONE, uid: self::OTHER_UID);

		self::assertSame([$follow, $comment], $this->getDigestIds());
	}

	public function testNotificationsOfBlockedActorsAreNotReturned(): void
	{
		DBA::insert('user-contact', ['cid' => self::ACTOR_1, 'uid' => self::UID, 'blocked' => true]);
		DBA::insert('user-contact', ['cid' => self::ACTOR_2, 'uid' => self::UID, 'is-blocked' => true]);

		$this->addNotification(self::ACTOR_1, $this->createUriId());
		$this->addNotification(self::ACTOR_2, $this->createUriId());
		$shown = $this->addNotification(self::ACTOR_3, $this->createUriId());

		self::assertSame([$shown], $this->getDigestIds());
	}

	public function testLikesAndAnnouncesAreOnlyReturnedWhenEnabled(): void
	{
		$thread = $this->createUriId();

		$comment  = $this->addNotification(self::ACTOR_1, $thread);
		$like     = $this->addNotification(self::ACTOR_2, $this->createUriId(), Activity::LIKE);
		$announce = $this->addNotification(self::ACTOR_3, $this->createUriId(), Activity::ANNOUNCE);
		// A newer filtered notification must not hide the comment of the same thread
		$dislike = $this->addNotification(self::ACTOR_2, $thread, Activity::DISLIKE);

		self::assertSame([$comment], $this->getDigestIds());

		$this->pconfig->set(self::UID, 'system', 'notify_like', true);
		$this->pconfig->set(self::UID, 'system', 'notify_announce', true);

		self::assertSame([$dislike, $announce, $like], $this->getDigestIds());
	}

	public function testNotifyTypeFiltersTheNotifications(): void
	{
		$tagged = $this->addNotification(self::ACTOR_1, $this->createUriId(), type: UserNotification::TYPE_EXPLICIT_TAGGED);
		$this->addNotification(self::ACTOR_1, $this->createUriId(), type: UserNotification::TYPE_THREAD_COMMENT);
		$shared = $this->addNotification(self::ACTOR_2, $this->createUriId(), type: UserNotification::TYPE_SHARED);
		$follow = $this->addNotification(self::ACTOR_3, $this->createUriId(), type: UserNotification::TYPE_FOLLOW);

		$this->pconfig->set(self::UID, 'system', 'notify_type', UserNotification::TYPE_EXPLICIT_TAGGED);

		self::assertSame([$follow, $shared, $tagged], $this->getDigestIds());
	}
}
