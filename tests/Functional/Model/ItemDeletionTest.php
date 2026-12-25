<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Base\Queue\Worker;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Tag;
use Friendica\Delivery\Protocol\Delivery;
use Friendica\Test\FixtureTestCase;

/**
 * Pins the behaviour of the deletion path in Post\Deletion.
 *
 * Fixture threads of user 1042 in api.fixture.php, written as user item / public copy:
 * - thread 1: parent 1/7 with the comments 2/8, 4/10 and 5/11
 * - thread 3: parent 3/9
 * - thread 6: parent 6/12
 * - thread 7: public copy 13 with the comment 14, no user item
 */
class ItemDeletionTest extends FixtureTestCase
{
	private const UID              = 1042;
	private const OTHER_UID        = 1043;
	private const THREAD_1         = [1501, 1502, 1504, 1505, 1507, 1508, 1510, 1511];
	private const NODEINFO_COUNTER = ['nodeinfo_total_posts', 'nodeinfo_total_comments', 'nodeinfo_local_posts', 'nodeinfo_local_comments'];

	protected function setUp(): void
	{
		parent::setUp();

		// The key-value storage is not part of the fixtures
		foreach (self::NODEINFO_COUNTER as $counter) {
			DI::keyValue()->set($counter, 10);
		}
	}

	/**
	 * @return int[]
	 */
	private function getDeletedIds(): array
	{
		$ids = array_column(DBA::selectToArray('post-user', ['id'], ['deleted' => true], ['order' => ['id']]), 'id');

		return array_map(intval(...), $ids);
	}

	/**
	 * @return array<int, array{string, int, int}> The parameters of the queued Notifier jobs
	 */
	private function getNotifierJobs(): array
	{
		$jobs = DBA::selectToArray('workerqueue', ['parameter'], ['command' => 'Notifier'], ['order' => ['id']]);

		return array_map(fn (array $job): array => json_decode((string) $job['parameter'], true), $jobs);
	}

	/**
	 * @return array<string, int>
	 */
	private function getNodeinfoChanges(): array
	{
		$changes = [];
		foreach (self::NODEINFO_COUNTER as $counter) {
			$changes[$counter] = DI::keyValue()->get($counter) - 10;
		}

		return array_filter($changes);
	}

	private function isHiddenForUser(int $uriId): bool
	{
		return DBA::exists('post-user', ['uri-id' => $uriId, 'uid' => self::UID, 'hidden' => true]);
	}

	/**
	 * Gives a second user a copy of thread 3 and returns the id of that item.
	 */
	private function copyThread3ToOtherUser(): int
	{
		DBA::insert('user', ['uid' => self::OTHER_UID, 'nickname' => 'other']);

		$item = DBA::selectFirst('post-user', [], ['id' => 1503]);
		unset($item['id']);
		DBA::insert('post-user', ['uid' => self::OTHER_UID, 'origin' => false] + $item);
		$id = DBA::lastInsertId();

		$thread = DBA::selectFirst('post-thread-user', [], ['uri-id' => 20003, 'uid' => self::UID]);
		DBA::insert('post-thread-user', ['uid' => self::OTHER_UID, 'origin' => false, 'post-user-id' => $id] + $thread);

		return $id;
	}

	public function testUnknownItemIsNotDeleted(): void
	{
		self::assertFalse(DI::postDeletion()->markForDeletionById(999));
		self::assertSame([], $this->getDeletedIds());
	}

	public function testItemIsOnlyDeletedOnce(): void
	{
		self::assertTrue(DI::postDeletion()->markForDeletionById(1503));
		self::assertFalse(DI::postDeletion()->markForDeletionById(1503));

		self::assertCount(1, $this->getNotifierJobs());
	}

	public function testOwnCommentTakesItsPublicCopyAlong(): void
	{
		self::assertTrue(DI::postDeletion()->markForDeletionById(1502));

		self::assertSame([1502, 1508], $this->getDeletedIds());
		self::assertSame([[Delivery::DELETION, 20002, self::UID]], $this->getNotifierJobs());
		self::assertSame(['nodeinfo_total_comments' => -1, 'nodeinfo_local_comments' => -1], $this->getNodeinfoChanges());
	}

	public function testOwnThreadTakesAllCommentsAlong(): void
	{
		self::assertTrue(DI::postDeletion()->markForDeletionById(1501));

		self::assertSame(self::THREAD_1, $this->getDeletedIds());
		self::assertFalse(DBA::exists('post-engagement', ['uri-id' => 20001]));
	}

	public function testOwnThreadNotifiesForEveryOwnItem(): void
	{
		DI::postDeletion()->markForDeletionById(1501);

		$notified = array_column($this->getNotifierJobs(), 1);
		sort($notified);

		self::assertSame([20001, 20002, 20004, 20005], $notified);
		self::assertSame(
			['nodeinfo_total_posts' => -1, 'nodeinfo_total_comments' => -3, 'nodeinfo_local_posts' => -1, 'nodeinfo_local_comments' => -3],
			$this->getNodeinfoChanges(),
		);
	}

	public function testThreadLeavesOtherThreadsAlone(): void
	{
		self::assertTrue(DI::postDeletion()->markForDeletionById(1506));

		self::assertSame([1506, 1512], $this->getDeletedIds());
	}

	public function testPublicThreadTakesItsCommentsAlong(): void
	{
		self::assertTrue(DI::postDeletion()->markForDeletionById(1513));

		self::assertSame([1513, 1514], $this->getDeletedIds());
	}

	public function testOwnPostTakesTheCopiesOfOtherUsersAlong(): void
	{
		$copyId = $this->copyThread3ToOtherUser();

		self::assertTrue(DI::postDeletion()->markForDeletionById(1503));

		self::assertSame([1503, 1509, $copyId], $this->getDeletedIds());
		self::assertSame([[Delivery::DELETION, 20003, self::UID]], $this->getNotifierJobs());
	}

	public function testCopyOfOtherUserLeavesTheOriginalAlone(): void
	{
		$copyId = $this->copyThread3ToOtherUser();

		self::assertTrue(DI::postDeletion()->markForDeletionById($copyId));

		self::assertSame([$copyId], $this->getDeletedIds());
		self::assertSame([], $this->getNotifierJobs());
	}

	public function testConditionDeletesEveryMatch(): void
	{
		DI::postDeletion()->markForDeletion(['uri-id' => [20002, 20003], 'uid' => self::UID]);

		self::assertSame([1502, 1503, 1508, 1509], $this->getDeletedIds());
	}

	public function testWithoutPriorityNobodyIsNotified(): void
	{
		self::assertTrue(DI::postDeletion()->markForDeletionById(1503, 0));

		self::assertSame([1503, 1509], $this->getDeletedIds());
		self::assertSame([], $this->getNotifierJobs());
	}

	public function testPublicCopyIsDeletedWithoutTheUserItem(): void
	{
		self::assertTrue(DI::postDeletion()->markForDeletionById(1509));

		self::assertSame([1509], $this->getDeletedIds());
		self::assertSame([], $this->getNotifierJobs());
		self::assertSame(['nodeinfo_total_posts' => -1], $this->getNodeinfoChanges());
	}

	public function testForeignThreadIsHiddenAndNotAnnounced(): void
	{
		DBA::update('post-user', ['origin' => false], ['id' => 1503]);

		self::assertTrue(DI::postDeletion()->markForDeletionById(1503));

		self::assertSame([1503, 1509], $this->getDeletedIds());
		self::assertTrue($this->isHiddenForUser(20003));
		self::assertSame([], $this->getNotifierJobs());
		self::assertSame(['nodeinfo_total_posts' => -1], $this->getNodeinfoChanges());
	}

	public function testOwnWallPostClearsTheTagCloud(): void
	{
		DI::cache()->set(Tag::TAG_CLOUD_CACHE_KEY . self::UID, [['friendica', 0.0, 1]]);

		self::assertTrue(DI::postDeletion()->markForDeletionById(1503));

		self::assertNull(DI::cache()->get(Tag::TAG_CLOUD_CACHE_KEY . self::UID));
	}

	public function testForeignWallPostKeepsTheTagCloud(): void
	{
		$cached = [['friendica', 0.0, 1]];
		DI::cache()->set(Tag::TAG_CLOUD_CACHE_KEY . self::UID, $cached);
		DBA::update('post-user', ['origin' => false], ['id' => 1503]);

		self::assertTrue(DI::postDeletion()->markForDeletionById(1503));

		self::assertSame($cached, DI::cache()->get(Tag::TAG_CLOUD_CACHE_KEY . self::UID));
	}

	public function testDeleteForUserRemovesOwnItem(): void
	{
		DI::postDeletion()->deleteForUser(['id' => 1503], self::UID);

		self::assertSame([1503, 1509], $this->getDeletedIds());
		self::assertTrue($this->isHiddenForUser(20003));
	}

	public function testDeleteForUserOnlyHidesPublicCopy(): void
	{
		DI::postDeletion()->deleteForUser(['id' => 1513], self::UID);

		self::assertSame([], $this->getDeletedIds());
		self::assertTrue($this->isHiddenForUser(20007));
	}

	public function testDeleteForUserIgnoresOtherUsers(): void
	{
		DI::postDeletion()->deleteForUser(['id' => 1503], self::OTHER_UID);
		DI::postDeletion()->deleteForUser(['id' => 1503], 0);

		self::assertSame([], $this->getDeletedIds());
		self::assertFalse($this->isHiddenForUser(20003));
	}

	public function testDefaultPriorityIsHigh(): void
	{
		DI::postDeletion()->markForDeletionById(1503);

		self::assertTrue(DBA::exists('workerqueue', ['command' => 'Notifier', 'priority' => Worker::PRIORITY_HIGH]));
	}

	public function testMissingThreadRowStillAnnouncesOwnItem(): void
	{
		DBA::delete('post-thread-user', ['uri-id' => 20003, 'uid' => self::UID]);

		self::assertTrue(DI::postDeletion()->markForDeletionById(1503));

		self::assertSame([1503, 1509], $this->getDeletedIds());
		self::assertSame([[Delivery::DELETION, 20003, self::UID]], $this->getNotifierJobs());
	}

	public function testDeprecatedItemMethodsDelegateToTheService(): void
	{
		self::assertTrue(Item::markForDeletionById(1503));
		Item::markForDeletion(['id' => 1506]);

		self::assertSame([1503, 1506, 1509, 1512], $this->getDeletedIds());
	}
}
