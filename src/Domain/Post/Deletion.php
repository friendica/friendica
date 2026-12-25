<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Domain\Post;

use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\KeyValueStorage\Capability\IManageKeyValuePairs;
use Friendica\Base\Queue\Worker;
use Friendica\Base\Queue\Enum\NotifierCommand;
use Friendica\Domain\Media\Photo;
use Friendica\Feature\Notification\Repository\Notification;
use Friendica\Feature\Notification\Repository\Notify;
use Friendica\Domain\Post\Repository\UserPost;
use Friendica\Base\Util\DateTimeFormat;
use Psr\Log\LoggerInterface;
use Friendica\Feature\Tag\Category;
use Friendica\Feature\Outbox\DeliveryData;
use Friendica\Feature\Channel\Engagement;

/**
 * Deletes posts on behalf of a user
 */
final readonly class Deletion
{
	public function __construct(
		private UserPost $userPosts,
		private IManageKeyValuePairs $keyValue,
		private Notify $notify,
		private Notification $notification,
		private LoggerInterface $logger,
		private ICanCache $cache,
	) {}

	/**
	 * Deletes the user's own matching posts and hides public posts from their timeline.
	 * Posts of other users are left alone.
	 *
	 * @param array $condition condition on `post-user-view`
	 */
	public function deleteForUser(array $condition, int $uid): void
	{
		if ($uid === 0) {
			return;
		}

		foreach ($this->userPosts->selectOwners($condition) as $post) {
			if (in_array($post['uid'], [$uid, 0], true)) {
				$this->userPosts->hide($post['uri-id'], $uid);
			}

			if ($post['uid'] === $uid) {
				$this->markForDeletionById($post['id'], Worker::PRIORITY_HIGH);
			} elseif ($post['uid'] !== 0) {
				$this->logger->warning('Wrong ownership. Not deleting item', ['id' => $post['id']]);
			}
		}
	}

	/**
	 * Deletes every matching post and notifies others about it - if it was ours.
	 *
	 * @param array $condition condition on `post-user-view`
	 */
	public function markForDeletion(array $condition, int $priority = Worker::PRIORITY_HIGH): void
	{
		foreach ($this->userPosts->selectOwners($condition) as $post) {
			$this->markForDeletionById($post['id'], $priority);
		}
	}

	/**
	 * Marks a post for deletion, deletes related data and notifies others about it - if it was ours.
	 * A priority of 0 skips the notification.
	 */
	public function markForDeletionById(int $itemId, int $priority = Worker::PRIORITY_HIGH): bool
	{
		$this->logger->info('Mark item for deletion by id', ['id' => $itemId]);
		// locate item to be deleted
		$fields = [
			'id', 'uri', 'uri-id', 'uid', 'parent', 'parent-uri-id', 'origin',
			'thr-parent-id', 'deleted', 'resource-id', 'event-id', 'vid', 'body',
			'verb', 'object-type', 'object', 'target', 'contact-id', 'psid', 'gravity', 'wall',
		];
		$item = Post::selectFirst($fields, ['id' => $itemId]);
		if (empty($item)) {
			$this->logger->info('Item not found.', ['id' => $itemId]);
			return false;
		}

		if ($item['deleted']) {
			$this->logger->info('Item has already been marked for deletion.', ['id' => $itemId]);
			return false;
		}

		$uriId   = (int) $item['uri-id'];
		$uid     = (int) $item['uid'];
		$gravity = (int) $item['gravity'];

		$parent = Post::selectFirst(['origin'], ['id' => $item['parent']]);
		if (empty($parent)) {
			$parent = ['origin' => false];
		}

		// clean up categories and tags so they don't end up as orphans
		Category::deleteByURIId($uriId, $uid);

		/*
		 * If item is a link to a photo resource, nuke all the associated photos
		 * (visitors will not have photo resources)
		 * This only applies to photos uploaded from the photos page. Photos inserted into a post do not
		 * generate a resource-id and therefore aren't intimately linked to the item.
		 */
		/// @TODO: this should first check if photo is used elsewhere
		if ($item['resource-id']) {
			Photo::delete(['resource-id' => $item['resource-id'], 'uid' => $uid]);
		}

		// If item is a link to an event, delete the event.
		// The posts are unlinked first, the foreign key would delete them before the Notifier can announce the deletion.
		if (intval($item['event-id'])) {
			Post::update(['event-id' => null], ['event-id' => $item['event-id']]);
			Event::delete((int) $item['event-id']);
		}

		// Set the item to "deleted"
		$itemFields = ['deleted' => true, 'edited' => DateTimeFormat::utcNow(), 'changed' => DateTimeFormat::utcNow()];
		Post::update($itemFields, ['id' => $item['id']]);

		if ($item['origin'] && $item['wall'] && $uid !== 0) {
			$this->cache->delete(Tag::TAG_CLOUD_CACHE_KEY . $uid);
		}

		Category::storeTextByURIId($uriId, $uid, '');

		if (!Post::exists(["`uri-id` = ? AND `uid` != 0 AND NOT `deleted`", $uriId])) {
			$this->markForDeletion(['uri-id' => $uriId, 'uid' => 0, 'deleted' => false], $priority);
		}

		if ($gravity === Item::GRAVITY_PARENT && !Post::exists(["`uri-id` = ? AND NOT `deleted`", $uriId])) {
			Engagement::delete($uriId);
		}

		DeliveryData::delete($uriId);

		// If it's the parent of a comment thread, kill all the kids
		if ($gravity === Item::GRAVITY_PARENT && !is_null($item['parent'])) {
			$this->markForDeletion(['parent' => $item['parent'], 'deleted' => false], $priority);
		}

		if ($uid === 0 && $gravity === Item::GRAVITY_PARENT) {
			$this->decrementCounter('nodeinfo_total_posts');
		} elseif ($uid === 0 && $gravity === Item::GRAVITY_COMMENT) {
			$this->decrementCounter('nodeinfo_total_comments');
		}

		// Is it our comment and/or our thread?
		if (($item['origin'] || $parent['origin']) && ($uid !== 0)) {
			if ($item['origin'] && $gravity === Item::GRAVITY_PARENT) {
				$this->decrementCounter('nodeinfo_local_posts');
			} elseif ($item['origin'] && $gravity === Item::GRAVITY_COMMENT) {
				$this->decrementCounter('nodeinfo_local_comments');
			}

			// When we delete the original post we will delete all existing copies on the server as well
			$this->markForDeletion(['uri-id' => $uriId, 'deleted' => false], $priority);

			// send the notification upstream/downstream
			if ($priority) {
				Worker::add(['priority' => $priority, 'dont_fork' => true], 'Notifier', NotifierCommand::Deletion->value, $uriId, $uid);
			}
		} elseif ($uid !== 0) {
			User::update($uriId, $uid, ['hidden' => true]);
			ThreadUser::update($uriId, $uid, ['hidden' => true]);
		}

		$this->notify->deleteForItem($uriId);
		$this->notification->deleteForItem($uriId);

		if (in_array($gravity, [Item::GRAVITY_ACTIVITY, Item::GRAVITY_COMMENT], true)) {
			Counts::update((int) $item['thr-parent-id'], (int) $item['parent-uri-id'], (int) $item['vid'], (string) $item['verb'], $item['body']);
		}

		$this->logger->info('Item has been marked for deletion.', ['id' => $itemId]);

		return true;
	}

	private function decrementCounter(string $counter): void
	{
		$this->keyValue->set($counter, ($this->keyValue->get($counter) ?? 0) - 1);
	}
}
