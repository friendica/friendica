<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content;

use Friendica\Content\Contact\NewThreadCounter;
use Friendica\Content\Contact\OwnerLink;
use Friendica\Content\Contact\Repository\ContactByType;
use Friendica\Content\Contact\Repository\OwnerThreads;
use Friendica\Content\Contact\Service\OwnerThreadSeen;
use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\Plaintext;
use Friendica\Content\Text\RenderedContent;
use Friendica\Content\Video\FetchState;
use Friendica\Content\Video\Repository\Videos;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Worker;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Verb;
use Friendica\Protocol\Activity;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Proxy;

/**
 * This class handles methods related to the subscribed video channels
 */
class VideoManager
{
	private const CACHE_KEY = 'VideoManager::countNewVideos:';

	/** @var array[] Channels per user, so that they are only fetched once per request */
	private array $channels = [];

	public function __construct(
		private readonly ContactByType $contacts,
		private readonly OwnerThreads $threads,
		private readonly OwnerThreadSeen $seen,
		private readonly OwnerLink $ownerLink,
		private readonly Videos $videos,
		private readonly L10n $l10n,
		private readonly NewThreadCounter $counter,
		private readonly RenderedContent $renderedContent,
		private readonly PostMediaRepository $postMedia,
	) {}

	/**
	 * Fetches the video channels that the user is subscribed to
	 *
	 * Following an account on PeerTube subscribes to all of its channels, so the channels of followed accounts are included.
	 * For these channels "id" and "pid" are the public contact id.
	 * Feeds that publish videos (e.g. video podcasts or YouTube channels) are included as well.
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

		$channels = $this->contacts->selectForUser($uid, [Contact::TYPE_COMMUNITY], true, true, true, ContactByType::VIDEO_MEDIA_TYPES);
		$accounts = array_column($this->contacts->selectForUser($uid, [Contact::TYPE_PERSON], true, true, true, ContactByType::VIDEO_MEDIA_TYPES), 'pid');

		$ownerIds = array_diff($this->videos->getAccountChannels($uid, $accounts), array_column($channels, 'pid'));

		$this->channels[$uid] = array_merge(
			$channels,
			$this->contacts->selectPublicForUser($uid, $ownerIds, [Contact::TYPE_COMMUNITY], ContactByType::VIDEO_MEDIA_TYPES),
			$this->contacts->selectFeedsForUser($uid, true),
		);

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
	 * Checks if the contact is a video channel or a feed that publishes videos
	 *
	 * @param array $contact Public contact with the fields network, media-type and contact-type
	 *
	 * @return bool
	 */
	public function isChannel(array $contact): bool
	{
		if (!in_array((int) $contact['media-type'], ContactByType::VIDEO_MEDIA_TYPES, true)) {
			return false;
		}

		return ($contact['network'] === Protocol::FEED) || ((int) $contact['contact-type'] === Contact::TYPE_COMMUNITY);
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
		$stats = [];

		foreach ($this->counter->getStats($uid, $pcids) as $pcid => $count) {
			$stats[$pcid] = [
				'videos' => $count['threads'],
				'new'    => $count['new'],
				'latest' => '',
			];
		}

		if (empty($stats)) {
			return [];
		}

		foreach ($this->videos->getLatestDates($uid, $pcids) as $pcid => $latest) {
			if (isset($stats[$pcid])) {
				$stats[$pcid]['latest'] = $latest;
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
		return $this->counter->countNew(self::CACHE_KEY, $uid, fn (): array => array_column($this->getList($uid), 'pid'));
	}

	/**
	 * Invalidates the cache of countNewVideos() for the user
	 *
	 * @param int $uid User id
	 */
	public function invalidateNewCache(int $uid): void
	{
		$this->counter->invalidate(self::CACHE_KEY, $uid);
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
	 * @throws \Exception
	 */
	public function getFetchState(int $pcid): FetchState
	{
		return $this->videos->getFetchState($pcid);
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
		$this->seen->markSeen($uid, [$pcid]);
		$this->invalidateNewCache($uid);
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
		$this->seen->markSeen($uid, array_column($this->getListByHost($uid, $host), 'pid'));
		$this->invalidateNewCache($uid);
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

		// When there are fewer unseen videos than wanted, these are all unseen videos, and the seen videos start after them.
		$visible = $this->videos->getUnseenVideos($uid, $pcids, $start + $limit, $search);

		if (count($visible) < $start + $limit) {
			$visible = $this->videos->addVideos($uid, $pcids, $visible, $start + $limit, $search);
		}

		return array_slice($visible, $start, $limit);
	}

	/**
	 * Fetches the newest unseen videos of the given channels
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the channels
	 * @param int   $limit Number of videos
	 *
	 * @return int[] Uri-ids of the videos
	 * @throws \Exception
	 */
	public function getUnseenVideoIds(int $uid, array $pcids, int $limit): array
	{
		if (empty($pcids)) {
			return [];
		}

		return $this->videos->getUnseenVideos($uid, $pcids, $limit);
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

		$posts     = $this->videos->getPosts($uid, $uriIds);
		$media     = $this->postMedia->selectByUriIds($uriIds);
		$previews  = $this->videos->getPreviews($uriIds);
		$durations = $this->videos->getDurations($uriIds);
		$unseen    = $this->threads->getUnseen($uid, $uriIds);
		$counts    = $this->getActivityCounts($uriIds);
		$comments  = $this->threads->getThreadStats($uid, $uriIds, [Item::GRAVITY_COMMENT]);

		$videos = [];
		foreach ($uriIds as $uriId) {
			if (empty($posts[$uriId])) {
				continue;
			}

			$post   = $posts[$uriId];
			$player = $this->getPlayerMedia($uid, $post, $media[$uriId] ?? []);

			$videos[] = [
				'id'           => $uriId,
				'display'      => $this->ownerLink->getPostLink($post['guid'], $backLink),
				'player'       => $player ? 'media/player/' . $player->id : '',
				'play'         => $this->l10n->t('Play'),
				'thumb'        => isset($previews[$uriId]) ? Post\Media::getPreviewUrlForId($previews[$uriId]['id'], $previews[$uriId]['url'], Proxy::SIZE_MEDIUM) : '',
				'duration'     => isset($durations[$uriId]) ? DateTimeFormat::formatDuration($durations[$uriId]) : '',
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
	 * Fetches the media that is played in the popup player
	 *
	 * @param int         $uid   User id
	 * @param array       $post  Post with the field post-type
	 * @param PostMedia[] $media Media of the post
	 *
	 * @return PostMedia|null Null when the video can't be played here, e.g. because the platform doesn't allow embedding
	 */
	private function getPlayerMedia(int $uid, array $post, array $media): ?PostMedia
	{
		// PeerTube provides several files per video, the same one as on the page of the post is used
		$attachments = $this->postMedia->splitMedia(new PostMedias($media));

		foreach ($attachments['visual'] as $entry) {
			if ($entry->isPlayable()) {
				return $entry;
			}
		}

		if ((int) $post['post-type'] !== Item::PT_DOCUMENT) {
			return null;
		}

		// Videos from video platforms (e.g. YouTube) are played in the embedded player of the page
		foreach ($attachments['link'] as $entry) {
			if ($entry->isEmbeddable() && $this->postMedia->mayEmbedMedia($uid, $entry)) {
				return $entry;
			}
		}

		return null;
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

		// The newest unseen video is preferred. Only for channels whose newest video isn't visible, the visible videos are searched separately.
		$latest = $this->videos->getLatestPerChannel($uid, $pcids, true);
		$latest += $this->videos->getLatestPerChannel($uid, array_values(array_diff($pcids, array_keys($latest))), false);

		foreach (array_diff($pcids, array_keys($latest)) as $pcid) {
			$uriIds = $this->videos->addVideos($uid, [$pcid], [], 1);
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
			'profile'       => $this->ownerLink->getContactPageLink($contact['id']),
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
		return 'videos/channel/' . rawurlencode($this->ownerLink->getId($contact));
	}
}
