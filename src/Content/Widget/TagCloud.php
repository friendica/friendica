<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\Widget;

use Friendica\App\BaseURL;
use Friendica\Content\Feature;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Database\Database;
use Friendica\Model\Contact;
use Friendica\Security\PostPermissions;

/**
 * Tag cloud of the wall posts of a user
 *
 * @author Rabuzarus
 */
final readonly class TagCloud
{
	private const CACHE_KEY = 'TagCloud:';

	public function __construct(
		private Database $database,
		private ICanCache $cache,
		private PostPermissions $postPermissions,
		private BaseURL $baseUrl,
		private L10n $l10n,
	) {}

	/**
	 * Construct a tag cloud block for the profile of a user
	 *
	 * @param int $uid   The user ID.
	 * @param int $limit Max number of displayed tags.
	 *
	 * @return string HTML formatted output.
	 * @throws \Exception
	 */
	public function getHTML(int $uid, int $limit = 50): string
	{
		if (empty($uid) || !Feature::isEnabled($uid, Feature::TAGCLOUD)) {
			return '';
		}

		$owner_id = Contact::getPublicIdByUserId($uid);
		if (!$owner_id) {
			return '';
		}

		$r = $this->getTags($uid, $limit, $owner_id);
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
	 * Get alphabetical sorted array of used tags of an user including
	 * a weighting by frequency of use.
	 *
	 * The result depends on the permissions of the visitor. It is cached until
	 * the user gets a new wall post or the cache expires.
	 *
	 * @param int $uid      The user ID.
	 * @param int $limit    Max number of displayed tags.
	 * @param int $owner_id The contact id of the owner of the tagged items.
	 *
	 * @return array        Alphabetical sorted array of used tags of an user.
	 * @throws \Exception
	 */
	private function getTags(int $uid, int $limit, int $owner_id): array
	{
		$sql_options = $this->postPermissions->getSQL($uid, 'post-user-view')
			. ' AND `post-user-view`.`wall` AND `post-user-view`.`owner-id` = ' . $owner_id . ' ';

		$last_post = $this->database->selectFirst('post-user', ['received'], ['uid' => $uid, 'wall' => true], ['order' => ['received' => true]]);
		$cachekey  = self::CACHE_KEY . $uid . ':' . hash('md5', $limit . ':' . $sql_options . ':' . ($last_post['received'] ?? ''));

		$tags = $this->cache->get($cachekey);
		if (is_array($tags)) {
			return $tags;
		}

		$tag_stmt = $this->database->p(
			"SELECT `name`, COUNT(`name`) AS `total` FROM `tag-search-view`
			LEFT JOIN `post-user-view` ON `tag-search-view`.`uri-id` = `post-user-view`.`uri-id` AND `tag-search-view`.`uid` = `post-user-view`.`uid`
			WHERE `tag-search-view`.`uid` = ?
			AND `post-user-view`.`visible` AND NOT `post-user-view`.`deleted`
			$sql_options
			GROUP BY `name` ORDER BY `total` DESC LIMIT ?",
			$uid,
			$limit,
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
