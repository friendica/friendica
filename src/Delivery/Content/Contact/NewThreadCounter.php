<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Contact;

use Friendica\Domain\Contact\Repository\OwnerThreads;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Cache\Enum\Duration;
use Friendica\Domain\Post\Item;

/**
 * Counts the threads and the new threads of owner contacts, like video channels or feeds.
 * The total number of new threads is meant for the navigation bar, so it is cached for a short time.
 */
class NewThreadCounter
{
	public function __construct(
		private readonly OwnerThreads $threads,
		private readonly ICanCache $cache,
	) {}

	/**
	 * Fetches the number of threads and the number of new threads per owner
	 *
	 * @param int   $uid   User id
	 * @param int[] $pcids Public contact ids of the owners
	 *
	 * @return array<int, array{threads: int, new: int}> Keyed by the public contact id. Owners without threads are missing.
	 * @throws \Exception
	 */
	public function getStats(int $uid, array $pcids): array
	{
		if (empty($pcids)) {
			return [];
		}

		$stats = [];

		foreach ($this->threads->countThreads($uid, $pcids) as $pcid => $count) {
			$stats[$pcid] = [
				'threads' => $count['threads'],
				'new'     => 0,
			];
		}

		foreach ($this->threads->countUnreadThreads($uid, $pcids, [Item::GRAVITY_PARENT]) as $pcid => $new) {
			if (isset($stats[$pcid])) {
				$stats[$pcid]['new'] = $new;
			}
		}

		return $stats;
	}

	/**
	 * Counts the new threads of all given owners
	 *
	 * @param string   $cacheKey Prefix of the cache key, the user id is appended
	 * @param int      $uid      User id
	 * @param callable $owners   Returns the public contact ids of the owners, it is only called when the number isn't cached
	 *
	 * @return int
	 * @throws \Exception
	 */
	public function countNew(string $cacheKey, int $uid, callable $owners): int
	{
		$count = $this->cache->get($cacheKey . $uid);
		if (is_int($count)) {
			return $count;
		}

		$pcids = $owners();
		$count = empty($pcids) ? 0 : array_sum($this->threads->countUnreadThreads($uid, $pcids, [Item::GRAVITY_PARENT]));

		$this->cache->set($cacheKey . $uid, $count, Duration::MINUTE);

		return $count;
	}

	/**
	 * Invalidates the cached number of new threads for the user
	 *
	 * @param string $cacheKey Prefix of the cache key that was used with countNew()
	 * @param int    $uid      User id
	 */
	public function invalidate(string $cacheKey, int $uid): void
	{
		$this->cache->delete($cacheKey . $uid);
	}
}
