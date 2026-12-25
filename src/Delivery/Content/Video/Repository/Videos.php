<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Video\Repository;

use Friendica\Domain\Contact\Repository\OwnerThreads;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Delivery\Content\Video\FetchState;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;

/**
 * Read repository for the videos of video channels
 */
class Videos
{
	public function __construct(
		private readonly Database $database,
		private readonly OwnerThreads $threads,
	) {}

	/**
	 * Fetches the channels in which the given accounts published videos that the user received
	 *
	 * @param int   $uid      User id
	 * @param int[] $accounts Public contact ids of the accounts
	 *
	 * @return int[] Public contact ids of the channels
	 * @throws \Exception
	 */
	public function getAccountChannels(int $uid, array $accounts): array
	{
		if (empty($accounts)) {
			return [];
		}

		// The optimizer otherwise scans all threads of the user instead of the few threads of the accounts
		return array_map(intval(...), array_column($this->database->toArray($this->database->p(
			"SELECT DISTINCT `owner-id` FROM `post-thread-user` FORCE INDEX (`author-id_created`)
				WHERE `author-id` IN (" . implode(', ', array_fill(0, count($accounts), '?')) . ") AND `uid` = ? AND NOT `deleted`",
			...$accounts,
			...[$uid],
		)), 'owner-id'));
	}

	/**
	 * Fetches the creation date of the newest video per channel
	 *
	 * Comments and views change the latest activity of the channel, so the date of the newest video is taken from the index.
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the channels
	 *
	 * @return array<int, string> Date keyed by the public contact id
	 * @throws \Exception
	 */
	public function getLatestDates(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		$dates  = [];
		$latest = $this->database->p(
			"SELECT `owner-id`, MAX(`created`) AS `latest` FROM `post-thread-user`
				WHERE `uid` IN (0, ?) AND `owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . ")
				GROUP BY `owner-id`",
			$uid,
			...$pcids,
		);
		while ($row = $this->database->fetch($latest)) {
			$dates[$row['owner-id']] = (string) $row['latest'];
		}
		$this->database->close($latest);

		return $dates;
	}

	/**
	 * Fetches the newest visible unseen videos of the given channels
	 *
	 * The videos are fetched in growing batches until the wanted number is reached or there are no more unseen videos.
	 *
	 * @param int    $uid    User id
	 * @param int[]  $pcids  Public contact ids of the channels
	 * @param int    $wanted Wanted number of videos
	 * @param string $search Search term for the title, all videos if it is empty
	 *
	 * @return int[] Uri-ids of the videos, the newest first
	 * @throws \Exception
	 */
	public function getUnseenVideos(int $uid, array $pcids, int $wanted, string $search = ''): array
	{
		[$searchSql, $searchParams] = $this->getSearchCondition($search);

		$placeholders = implode(', ', array_fill(0, count($pcids), '?'));

		$visible = [];
		$size    = $wanted + 5;
		$offset  = 0;

		// The join order is forced: The optimizer otherwise starts with all threads of the channels instead of the few unseen posts.
		do {
			$rows = $this->database->toArray($this->database->p(
				"SELECT `post-thread-user`.`uri-id`, `post-thread-user`.`uid`, `post-thread-user`.`post-user-id`, `post-thread-user`.`author-id` FROM `post-user`
					STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`uri-id` = `post-user`.`uri-id` AND `post-thread-user`.`uid` = `post-user`.`uid`
					WHERE `post-user`.`uid` = ? AND `post-user`.`unseen` AND `post-user`.`gravity` = ? AND NOT `post-user`.`hidden` AND NOT `post-user`.`deleted`
					AND `post-thread-user`.`owner-id` IN (" . $placeholders . ") AND NOT `post-thread-user`.`deleted`" . $searchSql . "
					ORDER BY `post-thread-user`.`created` DESC, `post-thread-user`.`uri-id` DESC LIMIT ? OFFSET ?",
				$uid,
				Item::GRAVITY_PARENT,
				...$pcids,
				...$searchParams,
				...[$size, $offset],
			));

			$complete = count($rows) < $size;
			$visible  = array_merge($visible, $this->threads->filterVisibleThreads($uid, $rows));

			$offset += $size;

			$size *= 2;
		} while (!$complete && count($visible) < $wanted);

		return array_slice($visible, 0, $wanted);
	}

	/**
	 * Fetches the newest video of each of the given channels
	 *
	 * Only the newest video of a channel is checked. When it isn't visible to the user, the channel is missing in the result.
	 *
	 * @param int   $uid        User id
	 * @param int[] $pcids      Public contact ids of the channels
	 * @param bool  $unseenOnly Only consider the unseen videos
	 *
	 * @return int[] Uri-id of the video keyed by the public contact id
	 * @throws \Exception
	 */
	public function getLatestPerChannel(int $uid, array $pcids, bool $unseenOnly): array
	{
		if (empty($pcids)) {
			return [];
		}

		$placeholders = implode(', ', array_fill(0, count($pcids), '?'));

		if ($unseenOnly) {
			$latest = "SELECT `post-thread-user`.`owner-id`, MAX(`post-thread-user`.`created`) AS `created` FROM `post-user`
				STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`uri-id` = `post-user`.`uri-id` AND `post-thread-user`.`uid` = `post-user`.`uid`
				WHERE `post-user`.`uid` = ? AND `post-user`.`unseen` AND `post-user`.`gravity` = ? AND NOT `post-user`.`hidden` AND NOT `post-user`.`deleted`
				AND `post-thread-user`.`owner-id` IN (" . $placeholders . ") AND NOT `post-thread-user`.`deleted`
				GROUP BY `post-thread-user`.`owner-id`";
			$params = [$uid, Item::GRAVITY_PARENT, ...$pcids, $uid];
			$uids   = "= ?";
		} else {
			$latest = "SELECT `owner-id`, MAX(`created`) AS `created` FROM `post-thread-user`
				WHERE `uid` IN (0, ?) AND `owner-id` IN (" . $placeholders . ") AND NOT `deleted`
				GROUP BY `owner-id`";
			$params = [$uid, ...$pcids, $uid];
			$uids   = "IN (0, ?)";
		}

		$rows = $this->database->toArray($this->database->p(
			"SELECT `post-thread-user`.`uri-id`, `post-thread-user`.`uid`, `post-thread-user`.`post-user-id`, `post-thread-user`.`author-id`, `post-thread-user`.`owner-id` FROM
				(" . $latest . ") AS `latest`
				STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`owner-id` = `latest`.`owner-id` AND `post-thread-user`.`created` = `latest`.`created`
				WHERE `post-thread-user`.`uid` " . $uids . " AND NOT `post-thread-user`.`deleted`",
			...$params,
		));

		$owners = array_column($rows, 'owner-id', 'uri-id');

		$videos = [];
		foreach ($this->threads->filterVisibleThreads($uid, $rows) as $uriId) {
			$videos[(int) $owners[$uriId]] ??= $uriId;
		}

		return $videos;
	}

	/**
	 * Adds the newest visible videos of the given channels until the wanted number is reached or there are no more videos
	 *
	 * @param int    $uid          User id
	 * @param int[]  $pcids        Public contact ids of the channels
	 * @param int[]  $visible      Uri-ids of the videos that are already fetched
	 * @param int    $wanted       Wanted number of videos
	 * @param string $search       Search term for the title, all videos if it is empty
	 *
	 * @return int[] Uri-ids of the videos
	 * @throws \Exception
	 */
	public function addVideos(int $uid, array $pcids, array $visible, int $wanted, string $search = ''): array
	{
		[$searchSql, $searchParams] = $this->getSearchCondition($search);

		$placeholders = implode(', ', array_fill(0, count($pcids), '?'));

		$size   = $wanted + 5;
		$offset = 0;

		// Without the index hint the optimizer walks through all threads of the user by creation date, which takes very long when only few of them match.
		// The page is sorted on the index alone, so only the rows of the page are read from the table. Sorting all rows of the channels needs a random read per row.
		do {
			$candidates = $this->database->toArray($this->database->p(
				"SELECT `post-thread-user`.`uri-id`, `post-thread-user`.`uid`, `post-thread-user`.`post-user-id`, `post-thread-user`.`author-id`, `post-thread-user`.`deleted` FROM
					(SELECT `uid`, `uri-id`, `created` FROM `post-thread-user` FORCE INDEX (`owner-id_created`) WHERE `uid` IN (0, ?) AND `owner-id` IN (" . $placeholders . ")" . $searchSql . "
						ORDER BY `created` DESC, `uri-id` DESC LIMIT ? OFFSET ?) AS `page`
				STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`uid` = `page`.`uid` AND `post-thread-user`.`uri-id` = `page`.`uri-id`
				ORDER BY `page`.`created` DESC, `page`.`uri-id` DESC",
				$uid,
				...$pcids,
				...$searchParams,
				...[$size, $offset],
			));

			$complete   = count($candidates) < $size;
			$candidates = array_filter($candidates, fn (array $candidate): bool => !$candidate['deleted']);
			$visible    = array_values(array_unique(array_merge($visible, $this->threads->filterVisibleThreads($uid, $candidates))));

			$offset += $size;

			$size *= 2;
		} while (!$complete && count($visible) < $wanted);

		return $visible;
	}

	/**
	 * Fetches the media with a preview picture of the given videos, preferring the video itself over a link preview
	 *
	 * @param int[] $uriIds Uri-ids of the videos
	 *
	 * @return array<int, array{id: int, url: string}> Id and url of the post-media entry keyed by the uri-id of the video
	 * @throws \Exception
	 */
	public function getPreviews(array $uriIds): array
	{
		$previews = [];

		$condition = DBA::mergeConditions(['uri-id' => $uriIds, 'type' => [PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS, PostMedia::TYPE_HTML]], ["`preview` IS NOT NULL AND `preview` != ''"]);

		foreach ($this->database->selectToArray('post-media', ['id', 'uri-id', 'type', 'url'], $condition) as $media) {
			if (!isset($previews[$media['uri-id']]) || ((int) $media['type'] !== PostMedia::TYPE_HTML)) {
				$previews[$media['uri-id']] = ['id' => (int) $media['id'], 'url' => (string) $media['url']];
			}
		}

		return $previews;
	}

	/**
	 * Fetches the duration of the given videos
	 *
	 * @param int[] $uriIds Uri-ids of the videos
	 *
	 * @return int[] Duration in seconds keyed by the uri-id of the video
	 * @throws \Exception
	 */
	public function getDurations(array $uriIds): array
	{
		$durations = [];

		$condition = DBA::mergeConditions(['uri-id' => $uriIds], ["`duration` IS NOT NULL"]);

		foreach ($this->database->selectToArray('post-media', ['uri-id', 'duration'], $condition) as $media) {
			$durations[$media['uri-id']] = max($durations[$media['uri-id']] ?? 0, (int) $media['duration']);
		}

		return $durations;
	}

	/**
	 * Checks whether the fetching of the latest videos of the channel is requested or running
	 *
	 * The worker doesn't add a task twice, so there is at most one open task with these parameters.
	 *
	 * @param int $pcid Public contact id of the channel
	 *
	 * @return FetchState
	 * @throws \Exception
	 */
	public function getFetchState(int $pcid): FetchState
	{
		$task = $this->database->selectFirst('workerqueue', ['pid'], ['command' => 'FetchOutbox', 'parameter' => json_encode([$pcid, 0]), 'done' => false]);
		if (empty($task)) {
			return FetchState::None;
		}

		return $task['pid'] ? FetchState::Running : FetchState::Queued;
	}

	/**
	 * Fetches the fields of the given videos that are needed for the display
	 *
	 * @param int   $uid    User id
	 * @param int[] $uriIds Uri-ids of the videos
	 *
	 * @return array<int, array{uri-id: int, guid: string, title: string, body: string, created: string, owner-id: int, owner-name: string, owner-addr: string, owner-link: string}> Keyed by the uri-id
	 * @throws \Exception
	 */
	public function getPosts(int $uid, array $uriIds): array
	{
		if (empty($uriIds)) {
			return [];
		}

		$posts = [];

		$fields = ['uri-id', 'guid', 'title', 'body', 'created', 'owner-id', 'owner-name', 'owner-addr', 'owner-link'];
		$rows   = Post::selectForUser($uid, $fields, DBA::mergeConditions(["(`uid` = 0 OR (`uid` = ? AND NOT `global`))", $uid], ['uri-id' => $uriIds]));
		while ($post = Post::fetch($rows)) {
			$posts[$post['uri-id']] ??= $post;
		}
		$this->database->close($rows);

		return $posts;
	}

	/**
	 * Creates the condition for a search in the title of the videos
	 *
	 * @param string $search Search term, no condition if it is empty
	 *
	 * @return array{0: string, 1: string[]} SQL condition and its parameters
	 */
	private function getSearchCondition(string $search): array
	{
		if ($search === '') {
			return ['', []];
		}

		return [" AND `post-thread-user`.`uri-id` IN (SELECT `uri-id` FROM `post-content` WHERE `title` LIKE ?)", ['%' . addcslashes($search, '\\%_') . '%']];
	}
}
