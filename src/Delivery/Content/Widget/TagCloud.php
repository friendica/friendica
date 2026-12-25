<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Widget;

use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Feature;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Cache\Enum\Duration;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Database\Database;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Tag;

/**
 * Tag cloud of the public wall posts of a user
 *
 * @author Rabuzarus
 */
final readonly class TagCloud
{
	private const LIMIT = 50;

	public function __construct(
		private Database $database,
		private ICanCache $cache,
		private BaseURL $baseUrl,
		private L10n $l10n,
	) {}

	/**
	 * Construct a tag cloud block for the profile of a user
	 *
	 * @param int $uid The user ID.
	 *
	 * @return string HTML formatted output.
	 * @throws \Exception
	 */
	public function getHTML(int $uid): string
	{
		if (empty($uid) || !Feature::isEnabled($uid, Feature::TAGCLOUD)) {
			return '';
		}

		$r = $this->getTags($uid);
		if (!count($r)) {
			return '';
		}

		$contact = $this->database->selectFirst('contact', ['url'], ['uid' => $uid, 'self' => true]);
		$url     = $this->baseUrl->remove($contact['url']);

		$tags = [];
		foreach ($r as $rr) {
			$tags[] = [
				'level' => $rr[2],
				'url'   => $url . '/conversations?tag=' . urlencode((string) $rr[0]),
				'name'  => $rr[0],
			];
		}

		$tpl = Renderer::getMarkupTemplate('widget/tagcloud.tpl');
		return Renderer::replaceMacros($tpl, [
			'$title' => $this->l10n->t('Tags'),
			'$tags'  => $tags,
		]);
	}

	/**
	 * Get alphabetical sorted array of the tags used in the public wall posts
	 * of an user including a weighting by frequency of use.
	 *
	 * The result is the same for every visitor. It is cached until a wall post
	 * of the user is stored, edited or deleted.
	 *
	 * @param int $uid The user ID.
	 *
	 * @return array Alphabetical sorted array of used tags of an user.
	 * @throws \Exception
	 */
	public function getTags(int $uid): array
	{
		$cachekey = Tag::TAG_CLOUD_CACHE_KEY . $uid;

		$tags = $this->cache->get($cachekey);
		if (is_array($tags)) {
			return $tags;
		}

		$tag_stmt = $this->database->p(
			"SELECT `tag`.`name`, COUNT(*) AS `total` FROM `post-origin`
			INNER JOIN `post-user` ON `post-user`.`id` = `post-origin`.`id`
			INNER JOIN `post-tag` ON `post-tag`.`uri-id` = `post-origin`.`uri-id` AND `post-tag`.`type` = ?
			INNER JOIN `tag` ON `tag`.`id` = `post-tag`.`tid`
			WHERE `post-origin`.`uid` = ? AND `post-origin`.`wall` AND `post-origin`.`private` != ?
			AND `post-user`.`visible` AND NOT `post-user`.`deleted`
			GROUP BY `tag`.`name` ORDER BY `total` DESC LIMIT ?",
			Tag::HASHTAG,
			$uid,
			Item::PRIVATE,
			self::LIMIT,
		);

		$tags = $this->tagCalc($this->database->toArray($tag_stmt));

		$this->cache->set($cachekey, $tags, Duration::WEEK);

		return $tags;
	}

	/**
	 * Calculate weighting of tags according to the frequency of use.
	 *
	 * @param array $arr Array of tags with tag name and total count of use.
	 * @return array     Alphabetical sorted array of used tags of an user.
	 */
	private function tagCalc(array $arr): array
	{
		$tags = [];
		$min  = 1000000000.0;
		$max  = -1000000000.0;
		$x    = 0;

		if (!$arr) {
			return [];
		}

		foreach ($arr as $rr) {
			$tags[$x][0] = $rr['name'];
			$tags[$x][1] = log((float) $rr['total']);
			$tags[$x][2] = 0;
			$min         = min($min, $tags[$x][1]);
			$max         = max($max, $tags[$x][1]);
			$x++;
		}

		usort($tags, fn (array $a, array $b): int => strtolower((string) $a[0]) <=> strtolower((string) $b[0]));
		$range = max(0.01, $max - $min) * 1.0001;

		for ($x = 0; $x < count($tags); $x++) {
			$tags[$x][2] = 1 + floor(9 * ($tags[$x][1] - $min) / $range);
		}

		return $tags;
	}
}
