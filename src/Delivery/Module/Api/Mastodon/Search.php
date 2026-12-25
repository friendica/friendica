<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Feature\Search\SearchIndex;
use Friendica\Domain\Post\Tag;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Util\Network;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Feature\Channel\Engagement;
use Friendica\Domain\Post\Media;

/**
 * @see https://docs.joinmastodon.org/methods/search/
 */
class Search extends BaseApi
{
	/**
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'account_id'         => 0,     // If provided, statuses returned will be authored only by this account
			'max_id'             => 0,     // Return results older than this id
			'min_id'             => 0,     // Return results immediately newer than this id
			'type'               => '',    // Enum(accounts, hashtags, statuses)
			'exclude_unreviewed' => false, // Filter out unreviewed tags? Defaults to false. Use true when trying to find trending tags.
			'q'                  => '',    // The search query
			'resolve'            => false, // Attempt WebFinger lookup. Defaults to false.
			'limit'              => 20,    // Maximum number of results to load, per type. Defaults to 20. Max 40.
			'offset'             => 0,     // Offset in search results. Used for pagination. Defaults to 0.
			'following'          => false, // Only include accounts that the user is following. Defaults to false.
		], $request);

		if (empty($request['q'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$limit = min($request['limit'], 40);

		if ((Network::isValidHttpUrl($request['q']) || Network::isValidAtUrl($request['q'])) && ($request['offset'] == 0)) {
			$this->searchLinks($uid, $request['q'], $request['type']);
		}

		$result = ['accounts' => [], 'statuses' => [], 'hashtags' => []];

		if (empty($request['type']) || ($request['type'] == 'accounts')) {
			$result['accounts'] = $this->searchAccounts($uid, $request['q'], $request['resolve'], $limit, $request['offset'], $request['following']);

			if (!is_array($result['accounts'])) {
				// Curbing the search if we got an exact result
				$request['type']    = 'accounts';
				$result['accounts'] = [$result['accounts']];
			}
		}

		if (empty($request['type']) || ($request['type'] == 'statuses')) {
			$result['statuses'] = $this->searchStatuses($uid, $request['q'], $request['account_id'], $request['max_id'], $request['min_id'], $limit, $request['offset']);

			if (!is_array($result['statuses'])) {
				// Curbing the search if we got an exact result
				$request['type']    = 'statuses';
				$result['statuses'] = [$result['statuses']];
			}
		}

		if ((empty($request['type']) || ($request['type'] == 'hashtags')) && (!str_contains((string) $request['q'], '@'))) {
			$result['hashtags'] = $this->searchHashtags($request['q'], $request['exclude_unreviewed'], $limit, $request['offset'], $this->parameters['version']);
		}

		$this->earlyJsonExit($result);
	}

	/**
	 * Search for links (either accounts or statuses). Return an empty result otherwise
	 *
	 * @param integer $uid  User id
	 * @param string  $q    Search term (HTTP link)
	 * @param string  $type Search type (or empty if not provided)
	 */
	private function searchLinks(int $uid, string $q, string $type)
	{
		$result = ['accounts' => [], 'statuses' => [], 'hashtags' => []];

		$data = ['uri-id' => -1, 'type' => PostMedia::TYPE_UNKNOWN, 'url' => $q];
		if (Network::isValidHttpUrl($q)) {
			$data = Media::fetchAdditionalData($data);
		}

		if ((empty($type) || ($type == 'statuses')) && in_array($data['type'], [PostMedia::TYPE_HTML, PostMedia::TYPE_ACTIVITY, PostMedia::TYPE_UNKNOWN])) {
			if (Network::isValidHttpUrl($q)) {
				$q = Network::convertToIdn($q);
			}
			// If the user-specific search failed, we search and probe a public post
			$item_id = Item::fetchByLink($q, $uid) ?: Item::fetchByLink($q);
			if ($item_id && $item = Post::selectFirst(['uri-id'], ['id' => $item_id])) {
				$result['statuses'] = [DI::mstdnStatus()->createFromUriId($item['uri-id'], $uid)];
				$this->earlyJsonExit($result);
			}
		}

		if ((empty($type) || ($type == 'accounts')) && in_array($data['type'], [PostMedia::TYPE_HTML, PostMedia::TYPE_ACCOUNT, PostMedia::TYPE_UNKNOWN])) {
			$id = Contact::getIdForURL($q, 0, false);
			if ($id) {
				$result['accounts'] = [DI::mstdnAccount()->createFromContactId($id, $uid)];
				$this->earlyJsonExit($result);
			}
		}

		if (in_array($data['type'], [PostMedia::TYPE_HTML, PostMedia::TYPE_TEXT, PostMedia::TYPE_ACCOUNT, PostMedia::TYPE_ACTIVITY, PostMedia::TYPE_UNKNOWN])) {
			$this->earlyJsonExit($result);
		}
	}

	/**
	 * @param int    $uid
	 * @param string $q
	 * @param bool   $resolve
	 * @param int    $limit
	 * @param int    $offset
	 * @param bool   $following
	 * @return array|\Friendica\Delivery\Api\Object\Mastodon\Account Object if result is absolute (exact account match), list if not
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \Friendica\Base\Network\HTTPException\NotFoundException
	 * @throws \ImagickException
	 */
	private function searchAccounts(int $uid, string $q, bool $resolve, int $limit, int $offset, bool $following)
	{
		$this->logger->debug('Search', ['q' => $q, 'resolve' => $resolve, 'offset' => $offset]);
		if (($offset == 0) && (strrpos($q, '@') > 0) && $id = Contact::getIdForURL(ltrim($q, '@'), 0, $resolve ? null : false)) {
			return DI::mstdnAccount()->createFromContactId($id, $uid);
		}

		$accounts = [];
		foreach (Contact::searchByName($q, '', false, $following ? $uid : 0, $limit, $offset) as $contact) {
			$accounts[] = DI::mstdnAccount()->createFromContactId($contact['id'], $uid);
		}

		return $accounts;
	}

	/**
	 * @param int    $uid
	 * @param string $q
	 * @param string $account_id
	 * @param int    $max_id
	 * @param int    $min_id
	 * @param int    $limit
	 * @param int    $offset
	 * @return \Friendica\Delivery\Api\Object\Mastodon\Status[] Object is result is absolute (exact post match), list if not
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \Friendica\Base\Network\HTTPException\NotFoundException
	 * @throws \ImagickException
	 */
	private function searchStatuses(int $uid, string $q, string $account_id, int $max_id, int $min_id, int $limit, int $offset)
	{
		$params = ['order' => ['uri-id' => true], 'limit' => [$offset, $limit]];

		if (str_starts_with($q, '#')) {
			$condition = ["`name` = ? AND (`uid` = ? OR (`uid` = ? AND NOT `global`))
				AND (`network` IN (?, ?, ?) OR (`uid` = ? AND `uid` != ?))",
				substr($q, 1), 0, $uid, Protocol::ACTIVITYPUB, Protocol::DFRN, Protocol::DIASPORA, $uid, 0];
			$table = 'tag-search-view';
		} else {
			$q         = Engagement::escapeKeywords($q);
			$condition = ["MATCH (`searchtext`) AGAINST (? IN BOOLEAN MODE) AND (NOT `restricted` OR `uri-id` IN (SELECT `uri-id` FROM `post-user` WHERE `uid` = ?))", $q, $uid];
			$table     = SearchIndex::getSearchTable();
		}

		$condition = DBA::mergeConditions($condition, ["NOT EXISTS(SELECT `post-thread-user`.`uri-id` FROM `post-thread-user`
			INNER JOIN `contact` AS `ownercontact` ON `ownercontact`.`id` = `post-thread-user`.`owner-id`
			INNER JOIN `contact` AS `authorcontact` ON `authorcontact`.`id` = `post-thread-user`.`author-id`
			WHERE `post-thread-user`.`uri-id` = `$table`.`uri-id`
			AND (`ownercontact`.`unsearchable` OR `authorcontact`.`unsearchable`))"]);

		if (!empty($account_id)) {
			$condition = DBA::mergeConditions($condition, ["`author-id` = ?", $account_id]);
		}

		if (!empty($max_id)) {
			$condition = DBA::mergeConditions($condition, ["`uri-id` < ?", $max_id]);
		}

		if (!empty($min_id)) {
			$condition = DBA::mergeConditions($condition, ["`uri-id` > ?", $min_id]);

			$params['order'] = ['uri-id'];
		}

		$items = DBA::select($table, ['uri-id'], $condition, $params);

		$statuses = [];
		while ($item = Post::fetch($items)) {
			self::setBoundaries($item['uri-id']);
			try {
				$statuses[] = DI::mstdnStatus()->createFromUriId($item['uri-id'], $uid);
			} catch (\Exception $exception) {
				$this->logger->info('Post not fetchable', ['uri-id' => $item['uri-id'], 'uid' => $uid, 'exception' => $exception]);
			}
		}
		DBA::close($items);

		if (!empty($min_id)) {
			$statuses = array_reverse($statuses);
		}

		$this->setPaginationLinkHeader();
		return $statuses;
	}

	private function searchHashtags(string $q, bool $exclude_unreviewed, int $limit, int $offset, int $version): array
	{
		$q = ltrim($q, '#');

		$params = ['order' => ['name'], 'limit' => [$offset, $limit]];

		$condition = ["`id` IN (SELECT `tid` FROM `post-tag` WHERE `type` = ?) AND `name` LIKE ?", Tag::HASHTAG, $q . '%'];

		$tags = DBA::selectToArray('tag', ['name'], $condition, $params);

		$hashtags = [];

		foreach ($tags as $tag) {
			if ($version == 1) {
				$hashtags[] = $tag['name'];
			} else {
				$hashtags[] = new \Friendica\Delivery\Api\Object\Mastodon\Tag(DI::baseUrl(), $tag);
			}
		}

		return $hashtags;
	}
}
