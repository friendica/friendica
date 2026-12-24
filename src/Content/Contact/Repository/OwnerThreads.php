<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\Contact\Repository;

use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Item;
use Friendica\Model\Post;

/**
 * Read repository for the threads of owner contacts, like groups or video channels.
 * The pages of groups and of video channels both read their threads through this class.
 */
class OwnerThreads
{
	// Like in Post::selectForUser(): hidden, deleted and blocked or ignored threads are skipped
	private const THREAD_VISIBLE = "`post-user`.`visible` AND NOT `post-user`.`deleted`
		AND NOT `post-user`.`author-id` IN (SELECT `cid` FROM `user-contact` WHERE `uid` = ? AND (`blocked` OR `ignored`))";

	// Date fields of post-thread-user that the threads can be ordered by
	private const ORDER_FIELDS = ['commented', 'created'];

	/** @var int[][] Blocked or ignored authors per user, so that they are only fetched once per request */
	private array $ignoredAuthors = [];

	public function __construct(
		private readonly Database $database,
	) {}

	/**
	 * Counts the threads with unread posts per owner
	 *
	 * @param int   $uid     User id
	 * @param int[] $pcids   Public contact ids of the owners
	 * @param int[] $gravity Gravities of the unread posts that are taken into account
	 *
	 * @return int[] Number of threads with unread posts, keyed by the public contact id. Owners without unread threads are missing.
	 * @throws \Exception
	 */
	public function countUnreadThreads(int $uid, array $pcids, array $gravity = [Item::GRAVITY_PARENT, Item::GRAVITY_COMMENT]): array
	{
		if (empty($pcids)) {
			return [];
		}

		$counts  = [];
		$authors = $this->getIgnoredAuthors($uid);

		// The join order is forced: The optimizer otherwise starts with all threads of the owners instead of the few unseen posts
		$unread = $this->database->p(
			"SELECT `post-thread-user`.`owner-id`, COUNT(DISTINCT `post-user`.`parent-uri-id`) AS `unread` FROM `post-user`
				STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`uri-id` = `post-user`.`parent-uri-id` AND `post-thread-user`.`uid` = `post-user`.`uid`
				WHERE `post-user`.`uid` = ? AND `post-user`.`unseen` AND NOT `post-user`.`hidden` AND NOT `post-user`.`deleted`
				AND `post-user`.`gravity` IN (" . implode(', ', array_fill(0, count($gravity), '?')) . ") AND `post-thread-user`.`owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . ")
				AND NOT `post-thread-user`.`deleted`" . $this->excludeAuthors($authors) . "
				GROUP BY `post-thread-user`.`owner-id`",
			$uid,
			...$gravity,
			...$pcids,
			...$authors,
		);
		while ($row = $this->database->fetch($unread)) {
			$counts[$row['owner-id']] = (int) $row['unread'];
		}
		$this->database->close($unread);

		return $counts;
	}

	/**
	 * Counts the threads and fetches the latest activity of the given owners
	 *
	 * The numbers are taken from the index of the thread table alone. Deleted threads and threads from blocked or ignored authors are left out,
	 * other visibility criteria are only checked when the threads are really displayed.
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the owners
	 *
	 * @return array<int, array{threads: int, commented: string}> Keyed by the public contact id
	 * @throws \Exception
	 */
	public function countThreads(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		$counts = [];

		$authors = $this->getIgnoredAuthors($uid);

		// Public threads are in the global copy, private ones in the copy of the user. Threads that are in both copies are counted once.
		$threads = $this->database->p(
			"SELECT `owner-id`, COUNT(DISTINCT `uri-id`) AS `threads`, MAX(`commented`) AS `commented`
				FROM `post-thread-user` WHERE `uid` IN (0, ?)
				AND `owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . ")
				AND NOT `deleted`" . $this->excludeAuthors($authors) . "
				GROUP BY `owner-id`",
			$uid,
			...$pcids,
			...$authors,
		);
		while ($row = $this->database->fetch($threads)) {
			$counts[$row['owner-id']] = [
				'threads'   => (int) $row['threads'],
				'commented' => (string) $row['commented'],
			];
		}
		$this->database->close($threads);

		return $counts;
	}

	/**
	 * Fetches the number of posts, the number of unread posts and the date of the latest post per thread in one go
	 *
	 * @param int   $uid          User id
	 * @param int[] $parentUriIds Uri-ids of the threads
	 * @param int[] $gravity      Gravities of the posts that are counted
	 *
	 * @return array<int, array{posts: int, unread: int, received: string}> Keyed by the uri-id of the thread
	 * @throws \Exception
	 */
	public function getThreadStats(int $uid, array $parentUriIds, array $gravity): array
	{
		if (empty($parentUriIds)) {
			return [];
		}

		$stats = [];

		$gravityPlaceholders = implode(', ', array_fill(0, count($gravity), '?'));
		$parentPlaceholders  = implode(', ', array_fill(0, count($parentUriIds), '?'));

		$posts = $this->database->p(
			"SELECT `parent-uri-id`, COUNT(*) AS `posts`, MAX(`received`) AS `received` FROM `post-user`
				WHERE (`uid` = 0 OR (`uid` = ? AND NOT `global`)) AND `visible` AND NOT `deleted` AND `gravity` IN (" . $gravityPlaceholders . ")
				AND `parent-uri-id` IN (" . $parentPlaceholders . ")
				GROUP BY `parent-uri-id`",
			$uid,
			...$gravity,
			...$parentUriIds,
		);
		while ($row = $this->database->fetch($posts)) {
			$stats[$row['parent-uri-id']] = [
				'posts'    => (int) $row['posts'],
				'unread'   => 0,
				'received' => $row['received'],
			];
		}
		$this->database->close($posts);

		$unread = $this->database->p(
			"SELECT `parent-uri-id`, COUNT(CASE WHEN `unseen` THEN 1 END) AS `unread` FROM `post-user`
				WHERE `uid` = ? AND `visible` AND NOT `deleted` AND `gravity` IN (" . $gravityPlaceholders . ")
				AND `parent-uri-id` IN (" . $parentPlaceholders . ")
				GROUP BY `parent-uri-id`",
			$uid,
			...$gravity,
			...$parentUriIds,
		);
		while ($row = $this->database->fetch($unread)) {
			if (isset($stats[$row['parent-uri-id']])) {
				$stats[$row['parent-uri-id']]['unread'] = (int) $row['unread'];
			}
		}
		$this->database->close($unread);

		return $stats;
	}

	/**
	 * Fetches the posts that the user hasn't seen yet
	 *
	 * @param int   $uid    User id
	 * @param int[] $uriIds Uri-ids of the posts
	 *
	 * @return int[] Uri-ids of the unseen posts
	 * @throws \Exception
	 */
	public function getUnseen(int $uid, array $uriIds): array
	{
		if (empty($uriIds) || !$uid) {
			return [];
		}

		return array_column($this->database->selectToArray('post-user', ['uri-id'], ['uid' => $uid, 'uri-id' => $uriIds, 'unseen' => true]), 'uri-id');
	}

	/**
	 * Fetches the threads of one or more owners, ordered by their latest comment
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the owners
	 * @param int   $start Offset
	 * @param int   $limit Number of threads
	 *
	 * @return int[] Uri-ids of the threads
	 * @throws \Exception
	 */
	public function getThreadIdsByComment(int $uid, array $pcids, int $start, int $limit): array
	{
		return $this->getThreadIds($uid, $pcids, $start, $limit, 'commented');
	}

	/**
	 * Fetches the threads of one or more owners, ordered by their creation date
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the owners
	 * @param int   $start Offset
	 * @param int   $limit Number of threads
	 *
	 * @return int[] Uri-ids of the threads
	 * @throws \Exception
	 */
	public function getThreadIdsByCreation(int $uid, array $pcids, int $start, int $limit): array
	{
		return $this->getThreadIds($uid, $pcids, $start, $limit, 'created');
	}

	/**
	 * Fetches the unseen threads of one or more owners, ordered by their creation date
	 *
	 * The threads are fetched in growing batches until the wanted number is reached or there are no more unseen threads.
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the owners
	 * @param int   $limit Number of threads
	 *
	 * @return int[] Uri-ids of the threads, the newest first
	 * @throws \Exception
	 */
	public function getUnseenThreadIdsByCreation(int $uid, array $pcids, int $limit): array
	{
		if (empty($pcids)) {
			return [];
		}

		$pcids   = array_values($pcids);
		$owners  = implode(', ', array_fill(0, count($pcids), '?'));
		$size    = $limit + 5;
		$offset  = 0;
		$visible = [];

		// The join order is forced: The optimizer otherwise starts with all threads of the owners instead of the few unseen posts.
		do {
			$candidates = $this->database->toArray($this->database->p(
				"SELECT `post-thread-user`.`uri-id`, `post-thread-user`.`uid`, `post-thread-user`.`author-id` FROM `post-user`
					STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`uri-id` = `post-user`.`uri-id` AND `post-thread-user`.`uid` = `post-user`.`uid`
					WHERE `post-user`.`uid` = ? AND `post-user`.`unseen` AND `post-user`.`gravity` = ? AND NOT `post-user`.`hidden` AND NOT `post-user`.`deleted`
					AND `post-thread-user`.`owner-id` IN (" . $owners . ") AND NOT `post-thread-user`.`deleted`
					ORDER BY `post-thread-user`.`created` DESC, `post-thread-user`.`uri-id` DESC LIMIT ? OFFSET ?",
				...array_merge([$uid, Item::GRAVITY_PARENT], $pcids, [$size, $offset]),
			));

			$complete = count($candidates) < $size;
			$visible  = array_merge($visible, $this->filterVisibleThreads($uid, $candidates));

			$offset += $size;

			$size *= 2;
		} while (!$complete && count($visible) < $limit);

		return array_slice($visible, 0, $limit);
	}

	/**
	 * Fetches the visible threads of one or more owners in the given order
	 *
	 * @param int    $uid   User id
	 * @param int[]  $pcids Public contact ids of the owners
	 * @param int    $start Offset
	 * @param int    $limit Number of threads
	 * @param string $order Date field the threads are ordered by, either "commented" or "created"
	 *
	 * @return int[] Uri-ids of the threads
	 * @throws \Exception
	 */
	private function getThreadIds(int $uid, array $pcids, int $start, int $limit, string $order): array
	{
		if (!in_array($order, self::ORDER_FIELDS, true)) {
			throw new \InvalidArgumentException('Unsupported order field: ' . $order);
		}

		if (empty($pcids)) {
			return [];
		}

		$pcids   = array_values($pcids);
		$owners  = implode(', ', array_fill(0, count($pcids), '?'));
		$wanted  = $start + $limit;
		$size    = $wanted + 5;
		$offset  = 0;
		$visible = [];

		do {
			// For "commented" only columns of the covering index "uid_owner-id_commented" are selected, otherwise the optimizer does not use it.
			// There is no such index for "created".
			$candidates = $this->database->toArray($this->database->p(
				"(SELECT `uri-id`, `uid`, `author-id`, `" . $order . "` FROM `post-thread-user` WHERE `uid` = 0 AND `owner-id` IN (" . $owners . ") AND NOT `deleted`
					ORDER BY `" . $order . "` DESC, `uri-id` DESC LIMIT ?)
				UNION ALL
				(SELECT `uri-id`, `uid`, `author-id`, `" . $order . "` FROM `post-thread-user` WHERE `uid` = ? AND `owner-id` IN (" . $owners . ") AND NOT `deleted`
					ORDER BY `" . $order . "` DESC, `uri-id` DESC LIMIT ?)
				ORDER BY `" . $order . "` DESC, `uri-id` DESC LIMIT ? OFFSET ?",
				...array_merge($pcids, [$offset + $size, $uid], $pcids, [$offset + $size, $size, $offset]),
			));

			$complete = count($candidates) < $size;
			$visible  = array_values(array_unique(array_merge($visible, $this->filterVisibleThreads($uid, $candidates))));

			$offset += $size;

			$size *= 2;
		} while (!$complete && count($visible) < $wanted);

		return array_slice($visible, $start, $limit);
	}

	/**
	 * Fetches the newest visible thread of each of the given owners, ordered by the creation date
	 *
	 * Usually the newest thread of an owner is visible. For the owners where it isn't (e.g. a hidden post or an ignored author),
	 * the older threads of these owners are fetched together in growing batches. Owners without visible threads are missing in the result.
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the owners
	 *
	 * @return int[] Uri-id of the thread keyed by the public contact id
	 * @throws \Exception
	 */
	public function getLatestThreadIdPerOwner(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		$pcids = array_values($pcids);

		$rows = $this->database->toArray($this->database->p(
			"SELECT `post-thread-user`.`uri-id`, `post-thread-user`.`uid`, `post-thread-user`.`author-id`, `post-thread-user`.`owner-id` FROM
				(SELECT `owner-id`, MAX(`created`) AS `created` FROM `post-thread-user`
					WHERE `uid` IN (0, ?) AND `owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . ") AND NOT `deleted`
					GROUP BY `owner-id`) AS `latest`
				STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`owner-id` = `latest`.`owner-id` AND `post-thread-user`.`created` = `latest`.`created`
				WHERE `post-thread-user`.`uid` IN (0, ?) AND NOT `post-thread-user`.`deleted`",
			...array_merge([$uid], $pcids, [$uid]),
		));

		$threads = $this->assignVisibleThreads($uid, $rows, []);

		$missing = array_values(array_diff($pcids, array_keys($threads)));
		if (empty($missing)) {
			return $threads;
		}

		$owners = implode(', ', array_fill(0, count($missing), '?'));
		$size   = 20;
		$offset = 0;

		do {
			$candidates = $this->database->toArray($this->database->p(
				"SELECT `uri-id`, `uid`, `author-id`, `owner-id` FROM `post-thread-user`
					WHERE `uid` IN (0, ?) AND `owner-id` IN (" . $owners . ") AND NOT `deleted`
					ORDER BY `created` DESC, `uri-id` DESC LIMIT ? OFFSET ?",
				...array_merge([$uid], $missing, [$size, $offset]),
			));

			$complete = count($candidates) < $size;
			$threads  = $this->assignVisibleThreads($uid, $candidates, $threads);

			$offset += $size;

			$size *= 2;
		} while (!$complete && array_diff($missing, array_keys($threads)));

		return $threads;
	}

	/**
	 * Adds the first visible thread of every owner to the given threads, owners that already have a thread are kept
	 *
	 * @param int   $uid        User id
	 * @param array $candidates Threads from post-thread-user with the owner-id, the newest first
	 * @param int[] $threads    Uri-id of the thread keyed by the public contact id
	 *
	 * @return int[] Uri-id of the thread keyed by the public contact id
	 * @throws \Exception
	 */
	private function assignVisibleThreads(int $uid, array $candidates, array $threads): array
	{
		$owners = array_column($candidates, 'owner-id', 'uri-id');

		foreach ($this->filterVisibleThreads($uid, $candidates) as $uriId) {
			$threads[(int) $owners[$uriId]] ??= $uriId;
		}

		return $threads;
	}

	/**
	 * Fetches the given threads with the requested fields
	 *
	 * @param int      $uid    User id
	 * @param int[]    $uriIds Uri-ids of the threads
	 * @param string[] $fields Fields of the post-user-view
	 *
	 * @return array<int, array> Posts keyed by the uri-id
	 * @throws \Exception
	 */
	public function getPosts(int $uid, array $uriIds, array $fields): array
	{
		if (empty($uriIds)) {
			return [];
		}

		$posts = [];

		$rows = Post::selectForUser($uid, array_unique(array_merge(['uri-id'], $fields)), DBA::mergeConditions(["(`uid` = 0 OR (`uid` = ? AND NOT `global`))", $uid], ['uri-id' => array_values($uriIds)]));
		while ($post = Post::fetch($rows)) {
			$posts[$post['uri-id']] ??= $post;
		}
		$this->database->close($rows);

		return $posts;
	}

	/**
	 * Removes the threads that the user mustn't see, like the ones from blocked or ignored authors.
	 * When a thread exists as a public row and as a user row, only the user row is used.
	 *
	 * @param int   $uid        User id
	 * @param array<array{uri-id: int, uid: int, author-id: int}> $candidates Threads from post-thread-user, in the order of the display
	 *
	 * @return int[] Uri-ids of the visible threads, in the order of the candidates
	 * @throws \Exception
	 */
	public function filterVisibleThreads(int $uid, array $candidates): array
	{
		$userRows = [];
		foreach ($candidates as $candidate) {
			if ((int) $candidate['uid'] !== 0) {
				$userRows[$candidate['uri-id']] = true;
			}
		}

		$authors    = array_flip($this->getIgnoredAuthors($uid));
		$candidates = array_filter($candidates, fn (array $candidate): bool => !isset($authors[$candidate['author-id']])
			&& ((int) $candidate['uid'] !== 0 || !isset($userRows[$candidate['uri-id']])));

		// The visibility is checked via the unique index of the post-user table
		$uriIdsByUid = [];
		foreach ($candidates as $candidate) {
			$uriIdsByUid[(int) $candidate['uid']][] = $candidate['uri-id'];
		}

		$ids = [];
		foreach ($uriIdsByUid as $threadUid => $uriIds) {
			foreach ($this->database->toArray($this->database->p(
				"SELECT `post-user`.`uri-id` FROM `post-user`
					WHERE `post-user`.`uid` = ? AND `post-user`.`uri-id` IN (" . implode(', ', array_fill(0, count($uriIds), '?')) . ") AND " . self::THREAD_VISIBLE,
				...array_merge([$threadUid], $uriIds, [$uid]),
			)) as $row) {
				$ids[$threadUid][$row['uri-id']] = true;
			}
		}

		$visible = [];
		foreach ($candidates as $candidate) {
			if (isset($ids[(int) $candidate['uid']][$candidate['uri-id']])) {
				$visible[] = $candidate['uri-id'];
			}
		}

		return $visible;
	}

	/**
	 * Fetches address, name and description of the given servers
	 *
	 * @param array $gsids Server ids
	 *
	 * @return array<int, array{id: int, url: string, site_name: ?string, info: ?string, platform: ?string}> Keyed by their id
	 * @throws \Exception
	 */
	public function getServers(array $gsids): array
	{
		$gsids = array_filter(array_unique($gsids));
		if (empty($gsids)) {
			return [];
		}

		return array_column($this->database->selectToArray('gserver', ['id', 'url', 'site_name', 'info', 'platform'], ['id' => array_values($gsids)]), null, 'id');
	}

	/**
	 * Fetches the contacts that the user has blocked or ignored
	 *
	 * The list is fetched separately and then used as a fixed list, so that the counting queries can be done on the index alone.
	 *
	 * @param int $uid User id
	 *
	 * @return int[] Public contact ids
	 * @throws \Exception
	 */
	private function getIgnoredAuthors(int $uid): array
	{
		if ($uid === 0) {
			return [];
		}

		$this->ignoredAuthors[$uid] ??= array_map(intval(...), array_column($this->database->selectToArray('user-contact', ['cid'], ["`uid` = ? AND (`blocked` OR `ignored`)", $uid]), 'cid'));

		return $this->ignoredAuthors[$uid];
	}

	/**
	 * Creates the condition that excludes threads from the given authors
	 *
	 * @param int[] $authors Public contact ids of the authors
	 *
	 * @return string SQL condition with placeholders for the authors, empty when there are no authors
	 */
	private function excludeAuthors(array $authors): string
	{
		if (empty($authors)) {
			return '';
		}

		return " AND NOT `post-thread-user`.`author-id` IN (" . implode(', ', array_fill(0, count($authors), '?')) . ")";
	}
}
