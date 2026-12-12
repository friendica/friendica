<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content;

use Friendica\Content\Contact\Repository\ContactByType;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\Plaintext;
use Friendica\Content\Text\RenderedContent;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\L10n;
use Friendica\Core\Worker;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\GServer;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Verb;
use Friendica\Protocol\Activity;
use Friendica\Util\Proxy;

/**
 * This class handles methods related to the subscribed video channels
 */
class VideoManager
{
	private const CACHE_KEY = 'VideoManager::countNewVideos:';

	// States of the fetching of the latest videos of a channel
	public const FETCH_NONE    = 0;
	public const FETCH_QUEUED  = 1;
	public const FETCH_RUNNING = 2;

	/** @var array[] Channels per user, so that they are only fetched once per request */
	private array $channels = [];

	public function __construct(
		private readonly ContactByType $contacts,
		private readonly GroupManager $groupManager,
		private readonly L10n $l10n,
		private readonly Database $database,
		private readonly ICanCache $cache,
		private readonly RenderedContent $renderedContent,
	) {}

	/**
	 * Fetches the video channels that the user is subscribed to
	 *
	 * Following an account on PeerTube subscribes to all of its channels, so the channels of followed accounts are included.
	 * For these channels "id" and "pid" are the public contact id.
	 *
	 * @param int $uid User id
	 *
	 * @return array{url: string, addr: string, alias: string, name: string, id: int, pid: int, micro: ?string, thumb: ?string, network: string, about: string, gsid: ?int}[]
	 * @throws \Exception
	 */
	public function getList(int $uid): array
	{
		if (isset($this->channels[$uid])) {
			return $this->channels[$uid];
		}

		$channels = $this->contacts->selectForUser($uid, [Contact::TYPE_COMMUNITY], true, true, true, GServer::VIDEO_PLATFORMS);
		$accounts = array_column($this->contacts->selectForUser($uid, [Contact::TYPE_PERSON], true, true, true, GServer::VIDEO_PLATFORMS), 'pid');

		$ownerIds = array_diff($this->getAccountChannels($uid, $accounts), array_column($channels, 'pid'));

		$this->channels[$uid] = array_merge($channels, $this->contacts->selectPublicForUser($uid, $ownerIds, [Contact::TYPE_COMMUNITY], GServer::VIDEO_PLATFORMS));

		return $this->channels[$uid];
	}

	/**
	 * Fetches the channels of the user, optionally only the ones on a single server
	 *
	 * @param int    $uid  User id
	 * @param string $host Host name of the server, all channels if it is empty
	 *
	 * @return array
	 * @throws \Exception
	 */
	public function getListByHost(int $uid, string $host = ''): array
	{
		$contacts = $this->getList($uid);
		if ($host === '') {
			return $contacts;
		}

		return array_values(array_filter($contacts, fn (array $contact): bool => strcasecmp(parse_url((string) $contact['url'], PHP_URL_HOST) ?: '', $host) === 0));
	}

	/**
	 * Checks if the user is subscribed to the channel, either directly or by following the account of the channel
	 *
	 * @param int $uid  User id
	 * @param int $pcid Public contact id of the channel
	 *
	 * @return bool
	 * @throws \Exception
	 */
	public function isSubscribed(int $uid, int $pcid): bool
	{
		return in_array($pcid, array_column($this->getList($uid), 'pid'));
	}

	/**
	 * Fetches the channels in which the given accounts published videos that the user received
	 *
	 * @param int   $uid      User id
	 * @param int[] $accounts Public contact ids of the accounts
	 *
	 * @return int[] Public contact ids of the channels
	 * @throws \Exception
	 */
	private function getAccountChannels(int $uid, array $accounts): array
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
	 * Fetches the number of videos, the number of new videos and the date of the newest video per channel
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the channels
	 *
	 * @return array Statistics keyed by the public contact id
	 * @throws \Exception
	 */
	public function getChannelStats(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		$stats = [];

		foreach ($this->groupManager->countThreads($uid, $pcids) as $pcid => $count) {
			$stats[$pcid] = [
				'videos' => $count['threads'],
				'new'    => 0,
				'latest' => '',
			];
		}

		// Comments and views change the latest activity of the channel, so the date of the newest video is taken from the index
		$latest = $this->database->p(
			"SELECT `owner-id`, MAX(`created`) AS `latest` FROM `post-thread-user`
				WHERE `uid` IN (0, ?) AND `owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . ")
				GROUP BY `owner-id`",
			$uid,
			...$pcids,
		);
		while ($row = $this->database->fetch($latest)) {
			if (isset($stats[$row['owner-id']])) {
				$stats[$row['owner-id']]['latest'] = (string) $row['latest'];
			}
		}
		$this->database->close($latest);

		foreach ($this->groupManager->countUnreadThreadsPerGroup($uid, $pcids, [Item::GRAVITY_PARENT]) as $pcid => $new) {
			if (isset($stats[$pcid])) {
				$stats[$pcid]['new'] = $new;
			}
		}

		return $stats;
	}

	/**
	 * Counts the new videos in all channels of the user
	 *
	 * This is meant for the navigation bar, so the number is cached for a short time.
	 *
	 * @param int $uid User id
	 *
	 * @return int
	 * @throws \Exception
	 */
	public function countNewVideos(int $uid): int
	{
		$count = $this->cache->get(self::CACHE_KEY . $uid);
		if (is_int($count)) {
			return $count;
		}

		$pcids = array_column($this->getList($uid), 'pid');
		$count = empty($pcids) ? 0 : array_sum($this->groupManager->countUnreadThreadsPerGroup($uid, $pcids, [Item::GRAVITY_PARENT]));

		$this->cache->set(self::CACHE_KEY . $uid, $count, Duration::MINUTE);

		return $count;
	}

	/**
	 * Invalidates the cache of countNewVideos() for the user
	 *
	 * @param int $uid User id
	 */
	public function invalidateNewCache(int $uid): void
	{
		$this->cache->delete(self::CACHE_KEY . $uid);
	}

	/**
	 * Requests the fetching of the latest videos of the channel
	 *
	 * @param int $pcid Public contact id of the channel
	 * @throws \Exception
	 */
	public function fetchLatestVideos(int $pcid): void
	{
		Worker::add(Worker::PRIORITY_MEDIUM, 'FetchOutbox', $pcid, 0);
	}

	/**
	 * Checks whether the fetching of the latest videos of the channel is requested or running
	 *
	 * The worker doesn't add a task twice, so there is at most one open task with these parameters.
	 *
	 * @param int $pcid Public contact id of the channel
	 *
	 * @return int One of the FETCH_* constants
	 * @throws \Exception
	 */
	public function getFetchState(int $pcid): int
	{
		$task = $this->database->selectFirst('workerqueue', ['pid'], ['command' => 'FetchOutbox', 'parameter' => json_encode([$pcid, 0]), 'done' => false]);
		if (empty($task)) {
			return self::FETCH_NONE;
		}

		return $task['pid'] ? self::FETCH_RUNNING : self::FETCH_QUEUED;
	}

	/**
	 * Marks all videos of a channel as seen
	 *
	 * @param int $uid  User id
	 * @param int $pcid Public contact id of the channel
	 * @throws \Exception
	 */
	public function markSeen(int $uid, int $pcid): void
	{
		Item::update(['unseen' => false], ["`uid` = ? AND `unseen` AND `parent-uri-id` IN (SELECT `uri-id` FROM `post-thread-user` WHERE `uid` = ? AND `owner-id` = ?)", $uid, $uid, $pcid]);
		$this->invalidateNewCache($uid);
		$this->groupManager->invalidateUnreadCache($uid);
	}

	/**
	 * Marks all videos of all channels of the user as seen
	 *
	 * @param int    $uid  User id
	 * @param string $host Limits the channels to the ones on this server, if it isn't empty
	 * @throws \Exception
	 */
	public function markAllSeen(int $uid, string $host = ''): void
	{
		$pcids = array_column($this->getListByHost($uid, $host), 'pid');
		if (empty($pcids)) {
			return;
		}

		Item::update(['unseen' => false], array_merge(["`uid` = ? AND `unseen` AND `parent-uri-id` IN (SELECT `uri-id` FROM `post-thread-user` WHERE `uid` = ? AND `owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . '))', $uid, $uid], $pcids));
		$this->invalidateNewCache($uid);
		$this->groupManager->invalidateUnreadCache($uid);
	}

	/**
	 * Fetches the videos of the given channels, the unseen ones first and the newest first within them
	 *
	 * @param int    $uid    User id
	 * @param int[]  $pcids  Public contact ids of the channels
	 * @param int    $start  Offset
	 * @param int    $limit  Number of videos
	 * @param string $search Search term for the title, all videos if it is empty
	 *
	 * @return int[] Uri-ids of the videos
	 * @throws \Exception
	 */
	public function getVideoIds(int $uid, array $pcids, int $start, int $limit, string $search = ''): array
	{
		if (empty($pcids)) {
			return [];
		}

		if ($search !== '') {
			$like         = '%' . addcslashes($search, '\\%_') . '%';
			$searchSql    = " AND `post-thread-user`.`uri-id` IN (SELECT `uri-id` FROM `post-content` WHERE `title` LIKE ?)";
			$searchParams = [$like];
		} else {
			$searchSql    = '';
			$searchParams = [];
		}

		// The unseen videos are only a few, so they are all fetched to know where the seen videos start.
		$visible = array_keys($this->getUnseenVideos($uid, $pcids, $searchSql, $searchParams));

		if (count($visible) < $start + $limit) {
			$visible = $this->addVideos($uid, $pcids, $visible, $start + $limit, $searchSql, $searchParams);
		}

		return array_slice($visible, $start, $limit);
	}

	/**
	 * Fetches the visible unseen videos of the given channels, the newest first
	 *
	 * @param int    $uid          User id
	 * @param int[]  $pcids        Public contact ids of the channels
	 * @param string $searchSql    Condition for the title, empty for all videos
	 * @param array  $searchParams Parameters of the condition
	 *
	 * @return int[] Public contact id of the channel keyed by the uri-id of the video
	 * @throws \Exception
	 */
	private function getUnseenVideos(int $uid, array $pcids, string $searchSql, array $searchParams): array
	{
		// The join order is forced: The optimizer otherwise starts with all threads of the channels instead of the few unseen posts.
		$rows = $this->database->toArray($this->database->p(
			"SELECT `post-thread-user`.`uri-id`, `post-thread-user`.`uid`, `post-thread-user`.`post-user-id`, `post-thread-user`.`author-id`, `post-thread-user`.`owner-id` FROM `post-user`
				STRAIGHT_JOIN `post-thread-user` ON `post-thread-user`.`uri-id` = `post-user`.`uri-id` AND `post-thread-user`.`uid` = `post-user`.`uid`
				WHERE `post-user`.`uid` = ? AND `post-user`.`unseen` AND `post-user`.`gravity` = ? AND NOT `post-user`.`hidden` AND NOT `post-user`.`deleted`
				AND `post-thread-user`.`owner-id` IN (" . implode(', ', array_fill(0, count($pcids), '?')) . ") AND NOT `post-thread-user`.`deleted`" . $searchSql . "
				ORDER BY `post-thread-user`.`created` DESC, `post-thread-user`.`uri-id` DESC",
			$uid,
			Item::GRAVITY_PARENT,
			...$pcids,
			...$searchParams,
		));

		$owners = array_column($rows, 'owner-id', 'uri-id');

		$unseen = [];
		foreach ($this->groupManager->filterVisibleThreads($uid, $rows) as $uriId) {
			$unseen[$uriId] = (int) $owners[$uriId];
		}

		return $unseen;
	}

	/**
	 * Adds the newest visible videos of the given channels until the wanted number is reached or there are no more videos
	 *
	 * @param int    $uid          User id
	 * @param int[]  $pcids        Public contact ids of the channels
	 * @param int[]  $visible      Uri-ids of the videos that are already fetched
	 * @param int    $wanted       Wanted number of videos
	 * @param string $searchSql    Condition for the title, empty for all videos
	 * @param array  $searchParams Parameters of the condition
	 *
	 * @return int[] Uri-ids of the videos
	 * @throws \Exception
	 */
	private function addVideos(int $uid, array $pcids, array $visible, int $wanted, string $searchSql, array $searchParams): array
	{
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
			$visible    = array_values(array_unique(array_merge($visible, $this->groupManager->filterVisibleThreads($uid, $candidates))));

			$offset += $size;

			$size *= 2;
		} while (!$complete && count($visible) < $wanted);

		return $visible;
	}

	/**
	 * Prepares the given videos for the display
	 *
	 * @param int    $uid      User id
	 * @param int[]  $uriIds   Uri-ids of the videos in the order of the display
	 * @param string $backLink Relative link of the page the videos are shown on
	 *
	 * @return array
	 * @throws \Exception
	 */
	public function getVideos(int $uid, array $uriIds, string $backLink): array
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

		$previews  = $this->getPreviews($uriIds);
		$durations = $this->getDurations($uriIds);
		$unseen    = $this->groupManager->getUnseen($uid, $uriIds);
		$counts    = $this->getActivityCounts($uriIds);
		$comments  = $this->groupManager->getThreadStats($uid, $uriIds, [Item::GRAVITY_COMMENT]);

		$videos = [];
		foreach ($uriIds as $uriId) {
			if (empty($posts[$uriId])) {
				continue;
			}

			$post = $posts[$uriId];

			$videos[] = [
				'id'           => $uriId,
				'display'      => $this->groupManager->getPostLink($post['guid'], $backLink),
				'thumb'        => isset($previews[$uriId]) ? Post\Media::getPreviewUrlForId($previews[$uriId], Proxy::SIZE_MEDIUM) : '',
				'duration'     => isset($durations[$uriId]) ? $this->formatDuration($durations[$uriId]) : '',
				'title'        => $post['title'] ?: Plaintext::shorten(BBCode::toPlaintext($post['body'], false), 100),
				'channel'      => $post['owner-name'],
				'channel_link' => $this->getLink(['id' => $post['owner-id'], 'addr' => $post['owner-addr'], 'url' => $post['owner-link']]),
				'created'      => $this->l10n->relativeTime($post['created']),
				'date'         => $this->l10n->fullDateTime($post['created']),
				'unseen'       => in_array($uriId, $unseen),
				'views'        => $counts[$uriId]['views']   ?? 0,
				'likes'        => $counts[$uriId]['likes']   ?? 0,
				'comments'     => $comments[$uriId]['posts'] ?? 0,
			];
		}

		return $videos;
	}

	/**
	 * Counts the views and likes of the given videos. PeerTube distributes a view activity for every view.
	 *
	 * @param array $uriIds
	 *
	 * @return array Number of views and likes, indexed by the uri-id
	 * @throws \Exception
	 */
	private function getActivityCounts(array $uriIds): array
	{
		$counts = [];

		$views = [Verb::getID(Activity::VIEW), Verb::getID(Activity::READ)];
		$like  = Verb::getID(Activity::LIKE);

		foreach (Post\Counts::get(['uri-id' => $uriIds, 'vid' => array_merge($views, [$like])]) as $count) {
			$counts[$count['uri-id']] ??= ['views' => 0, 'likes' => 0];
			if (in_array((int) $count['vid'], $views, true)) {
				$counts[$count['uri-id']]['views'] += (int) $count['count'];
			} elseif ((int) $count['vid'] === $like) {
				$counts[$count['uri-id']]['likes'] += (int) $count['count'];
			}
		}

		return $counts;
	}

	/**
	 * Fetches the media with a preview picture of the given videos, preferring the video itself over a link preview
	 *
	 * @param int[] $uriIds Uri-ids of the videos
	 *
	 * @return int[] Id of the post-media entry keyed by the uri-id of the video
	 * @throws \Exception
	 */
	private function getPreviews(array $uriIds): array
	{
		$previews = [];

		$condition = DBA::mergeConditions(['uri-id' => $uriIds, 'type' => [PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS, PostMedia::TYPE_HTML]], ["`preview` IS NOT NULL AND `preview` != ''"]);

		foreach ($this->database->selectToArray('post-media', ['id', 'uri-id', 'type'], $condition) as $media) {
			if (!isset($previews[$media['uri-id']]) || ((int) $media['type'] !== PostMedia::TYPE_HTML)) {
				$previews[$media['uri-id']] = (int) $media['id'];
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
	private function getDurations(array $uriIds): array
	{
		$durations = [];

		$condition = DBA::mergeConditions(['uri-id' => $uriIds], ["`duration` IS NOT NULL"]);

		foreach ($this->database->selectToArray('post-media', ['uri-id', 'duration'], $condition) as $media) {
			$durations[$media['uri-id']] = max($durations[$media['uri-id']] ?? 0, (int) $media['duration']);
		}

		return $durations;
	}

	/**
	 * Formats a duration like "39:09" or "1:02:03"
	 *
	 * @param int $seconds Duration in seconds
	 *
	 * @return string
	 */
	private function formatDuration(int $seconds): string
	{
		if ($seconds >= 3600) {
			return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
		}

		return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
	}

	/**
	 * Fetches the most recent video of each channel
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the channels
	 *
	 * @return int[] Uri-id of the video keyed by the public contact id
	 * @throws \Exception
	 */
	public function getLatestVideos(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		// The unseen videos of all channels are fetched at once, only the channels without unseen videos need a query of their own
		$unseen = [];
		foreach ($this->getUnseenVideos($uid, $pcids, '', []) as $uriId => $pcid) {
			$unseen[$pcid] ??= $uriId;
		}

		$latest = [];

		foreach ($pcids as $pcid) {
			$uriIds = isset($unseen[$pcid]) ? [$unseen[$pcid]] : $this->addVideos($uid, [$pcid], [], 1, '', []);
			if (!empty($uriIds)) {
				$latest[$pcid] = $uriIds[0];
			}
		}

		return $latest;
	}

	/**
	 * Prepares the header of a channel (name, avatar, statistics and description) for the display
	 *
	 * @param array $contact Public contact of the channel
	 * @param int   $uid     User id
	 *
	 * @return array
	 * @throws \Exception
	 */
	public function getHeader(array $contact, int $uid): array
	{
		$stats = $this->getChannelStats($uid, [$contact['id']])[$contact['id']] ?? ['videos' => 0, 'new' => 0];

		return [
			'title'         => $contact['name'],
			'profile'       => Contact::magicLinkByContact($contact),
			'thumb'         => Contact::getThumb($contact),
			'about'         => $this->renderedContent->convert($contact['uri-id'], $contact['about'], BBCode::EXTERNAL),
			'readonly'      => !$this->isSubscribed($uid, $contact['id']),
			'threads_label' => $this->l10n->t('Videos'),
			'threads_count' => $stats['videos'],
			'unread_label'  => $this->l10n->t('New'),
			'unread_count'  => $stats['new'],
		];
	}

	/**
	 * Creates the link to the page of a channel. Local channels are addressed by their nickname, remote ones by their address.
	 *
	 * @param array $contact Contact with id, url and addr fields
	 *
	 * @return string
	 */
	public function getLink(array $contact): string
	{
		return 'videos/channel/' . rawurlencode($this->groupManager->getGroupId($contact));
	}
}
