<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Feed;

use Friendica\Delivery\Content\Contact\NewThreadCounter;
use Friendica\Domain\Contact\Repository\ContactByType;
use Friendica\Domain\Contact\Repository\OwnerThreads;
use Friendica\Delivery\Content\Contact\Service\OwnerThreadSeen;

/**
 * This class handles the subscribed RSS/Atom feeds of a user, their posts and the seen state of the posts
 */
class FeedManager
{
	private const CACHE_KEY = 'FeedManager::countNewPosts:';

	/** @var array[] Feeds per user, so that they are only fetched once per request */
	private array $feeds = [];

	public function __construct(
		private readonly ContactByType $contacts,
		private readonly OwnerThreads $threads,
		private readonly OwnerThreadSeen $seen,
		private readonly NewThreadCounter $counter,
	) {}

	/**
	 * Fetches the feeds that the user is subscribed to. Feeds that publish videos are shown as video channels instead.
	 *
	 * @param int $uid User id
	 *
	 * @return array{url: string, addr: string, alias: string, name: string, id: int, pid: int, uri-id: int, micro: ?string, thumb: ?string, updated: string, network: string, about: string, gsid: ?int}[]
	 * @throws \Exception
	 */
	public function getList(int $uid): array
	{
		$this->feeds[$uid] ??= $this->contacts->selectFeedsForUser($uid, false);

		return $this->feeds[$uid];
	}

	/**
	 * Fetches a single feed that the user is subscribed to
	 *
	 * @param int $uid  User id
	 * @param int $pcid Public contact id of the feed
	 *
	 * @return array Feed in the format of getList(), empty if the user isn't subscribed to it
	 * @throws \Exception
	 */
	public function getFeed(int $uid, int $pcid): array
	{
		return array_column($this->getList($uid), null, 'pid')[$pcid] ?? [];
	}

	/**
	 * Fetches the feeds of the user, optionally only the ones on a single server
	 *
	 * @param int    $uid  User id
	 * @param string $host Host name of the server, all feeds if it is empty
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
	 * Fetches the number of posts and the number of new posts per feed
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 *
	 * @return array<int, array{posts: int, new: int}> Statistics keyed by the public contact id
	 * @throws \Exception
	 */
	public function getFeedStats(int $uid, array $pcids): array
	{
		return array_map(fn (array $count): array => ['posts' => $count['threads'], 'new' => $count['new']], $this->counter->getStats($uid, $pcids));
	}

	/**
	 * Counts the new posts in all feeds of the user
	 *
	 * This is meant for the navigation bar, so the number is cached for a short time.
	 *
	 * @param int $uid User id
	 *
	 * @return int
	 * @throws \Exception
	 */
	public function countNewPosts(int $uid): int
	{
		return $this->counter->countNew(self::CACHE_KEY, $uid, fn (): array => array_column($this->getList($uid), 'pid'));
	}

	/**
	 * Invalidates the cache of countNewPosts() for the user
	 *
	 * @param int $uid User id
	 */
	public function invalidateNewCache(int $uid): void
	{
		$this->counter->invalidate(self::CACHE_KEY, $uid);
	}

	/**
	 * Marks all posts of a feed as seen
	 *
	 * @param int $uid  User id
	 * @param int $pcid Public contact id of the feed
	 * @throws \Exception
	 */
	public function markSeen(int $uid, int $pcid): void
	{
		$this->seen->markSeen($uid, [$pcid]);
		$this->invalidateNewCache($uid);
	}

	/**
	 * Marks a single post of one of the feeds of the user as seen
	 *
	 * @param int $uid   User id
	 * @param int $uriId Uri-id of the post
	 * @throws \Exception
	 */
	public function markPostSeen(int $uid, int $uriId): void
	{
		$this->seen->markThreadSeen($uid, array_column($this->getList($uid), 'pid'), $uriId);
		$this->invalidateNewCache($uid);
	}

	/**
	 * Marks all posts of all feeds of the user as seen
	 *
	 * @param int    $uid  User id
	 * @param string $host Limits the feeds to the ones on this server, if it isn't empty
	 * @throws \Exception
	 */
	public function markAllSeen(int $uid, string $host = ''): void
	{
		$this->seen->markSeen($uid, array_column($this->getListByHost($uid, $host), 'pid'));
		$this->invalidateNewCache($uid);
	}

	/**
	 * Fetches the newest posts of the given feeds, ordered by the date of the entries in the feeds
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 * @param int   $start Offset
	 * @param int   $limit Number of posts
	 *
	 * @return int[] Uri-ids of the posts
	 * @throws \Exception
	 */
	public function getPostIds(int $uid, array $pcids, int $start, int $limit): array
	{
		return $this->threads->getThreadIdsByCreation($uid, $pcids, $start, $limit);
	}

	/**
	 * Fetches the newest unseen posts of the given feeds, ordered by the date of the entries in the feeds
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 * @param int   $limit Number of posts
	 *
	 * @return int[] Uri-ids of the posts
	 * @throws \Exception
	 */
	public function getUnseenPostIds(int $uid, array $pcids, int $limit): array
	{
		return $this->threads->getUnseenThreadIdsByCreation($uid, $pcids, $limit);
	}

	/**
	 * Fetches the newest post of every given feed
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the feeds
	 *
	 * @return int[] Uri-id of the newest post, keyed by the public contact id. Feeds without posts are missing.
	 * @throws \Exception
	 */
	public function getLatestPostIds(int $uid, array $pcids): array
	{
		return $this->threads->getLatestThreadIdPerOwner($uid, $pcids);
	}

	/**
	 * Creates the link to the page of a feed
	 *
	 * @param array $contact Feed with the public contact id in the pid field
	 *
	 * @return string
	 */
	public function getLink(array $contact): string
	{
		return 'feeds/feed/' . $contact['pid'];
	}
}
