<?php

// Copyright (C) 2010-2024, the Friendica project
// SPDX-FileCopyrightText: 2010-2024 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\Contact\Repository;

use Friendica\Core\Protocol;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\GServer;
use Friendica\Model\Item;

/**
 * Read repository for user contacts grouped by contact type.
 */
class ContactByType
{
	private const FIELDS = ['id', 'pid', 'url', 'addr', 'alias', 'name', 'micro', 'thumb', 'avatar', 'network', 'uid', 'about', 'gsid'];

	// Platforms whose contacts aren't shown when no platforms are given
	private const EXCLUDED_PLATFORMS = [...GServer::VIDEO_PLATFORMS, 'wordpress'];

	// Media types of feeds that publish videos, either as files or embedded from a video platform
	public const VIDEO_MEDIA_TYPES = [Item::PT_VIDEO, Item::PT_DOCUMENT];

	public function __construct(private readonly Database $database) {}

	/**
	 * Selects visible user contacts for the provided contact types.
	 *
	 * @param int[]|null $mediaTypes Only contacts that publish these media types, null for all contacts except the ones on video and blog platforms
	 *
	 * @return array<int, array{url: string, alias: string, name: string, id: int, pid: int, micro: string, thumb: string, network: string, about: string, addr: string, gsid: int|null}>
	 * @throws \Exception
	 */
	public function selectForUser(int $uid, array $contactTypes, bool $lastItem, bool $showHidden = true, bool $showPrivate = false, ?array $mediaTypes = null): array
	{
		if (empty($contactTypes)) {
			return [];
		}

		$params = ['order' => $lastItem ? ['last-item' => true] : ['name']];

		$condition = [
			'contact-type' => $contactTypes,
			'network'      => $mediaTypes === null ? [Protocol::DFRN, Protocol::ACTIVITYPUB, Protocol::MAIL] : [Protocol::DFRN, Protocol::ACTIVITYPUB],
			'uid'          => $uid,
			'blocked'      => false,
			'pending'      => false,
			'archive'      => false,
		];

		if ($mediaTypes === null) {
			// Mail contacts have no server and so no platform
			$condition = DBA::mergeConditions($condition, ["(`platform` NOT IN (" . implode(', ', array_fill(0, count(self::EXCLUDED_PLATFORMS), '?')) . ") OR `network` = ?)", ...[...self::EXCLUDED_PLATFORMS, Protocol::MAIL]]);
		} else {
			$condition = DBA::mergeConditions($condition, ['media-type' => $mediaTypes]);
		}

		if (!$showPrivate) {
			$condition = DBA::mergeConditions($condition, ['manually-approve' => false]);
		}

		if (!$showHidden) {
			$condition = DBA::mergeConditions($condition, ['hidden' => false]);
		}

		return array_map($this->format(...), $this->database->selectToArray('account-user-view', self::FIELDS, $condition, $params));
	}

	/**
	 * @param array $contact Row of the account-user-view
	 *
	 * @return array{url: string, alias: string, name: string, id: int, pid: int, micro: string, thumb: string, network: string, about: string, addr: string, gsid: int|null}
	 */
	private function format(array $contact): array
	{
		return [
			'url'     => $contact['url'],
			'addr'    => $contact['addr'],
			'alias'   => $contact['alias'],
			'name'    => $contact['name'],
			'id'      => $contact['id'],
			'pid'     => $contact['pid'],
			'micro'   => $contact['micro'],
			'thumb'   => $contact['thumb'],
			'network' => $contact['network'],
			'about'   => $contact['about'] ?? '',
			'gsid'    => $contact['gsid'],
		];
	}

	/**
	 * Selects the RSS/Atom feeds that the user is subscribed to, in the format of selectForUser().
	 * The avatar fields are taken from the user contact, since feeds only have their avatar there.
	 * The uri-id is needed for the rendering of the description.
	 *
	 * @param int  $uid    User id
	 * @param bool $videos Only the feeds that publish videos when true, only the other feeds when false
	 *
	 * @return array<int, array{url: string, alias: string, name: string, id: int, pid: int, uri-id: int, micro: string, thumb: string, updated: string, network: string, about: string, addr: string, gsid: int|null}>
	 * @throws \Exception
	 */
	public function selectFeedsForUser(int $uid, bool $videos): array
	{
		$condition = [
			'network' => Protocol::FEED,
			'rel'     => [Contact::SHARING, Contact::FRIEND],
			'uid'     => $uid,
			'blocked' => false,
			'pending' => false,
			'archive' => false,
		];

		if ($videos) {
			$condition['media-type'] = self::VIDEO_MEDIA_TYPES;
		} else {
			$condition = DBA::mergeConditions($condition, ["NOT `media-type` IN (" . implode(', ', array_fill(0, count(self::VIDEO_MEDIA_TYPES), '?')) . ")", ...self::VIDEO_MEDIA_TYPES]);
		}

		$contacts = $this->database->selectToArray('account-user-view', self::FIELDS, $condition, ['order' => ['last-item' => true]]);
		if (empty($contacts)) {
			return [];
		}

		$avatars = array_column($this->database->selectToArray('contact', ['id', 'uri-id', 'micro', 'thumb', 'updated'], ['id' => array_column($contacts, 'id')]), null, 'id');
		return array_map(fn (array $contact): array => array_merge($this->format($contact), [
			'uri-id'  => (int) ($avatars[$contact['id']]['uri-id'] ?? 0),
			'micro'   => $avatars[$contact['id']]['micro']   ?? '',
			'thumb'   => $avatars[$contact['id']]['thumb']   ?? '',
			'updated' => $avatars[$contact['id']]['updated'] ?? '',
		]), $contacts);
	}

	/**
	 * Selects public contacts that the user isn't directly connected with, in the format of selectForUser().
	 * Contacts that the user has blocked or ignored are left out.
	 *
	 * @param int      $uid          User id
	 * @param int[]    $ids          Public contact ids
	 * @param int[]    $contactTypes Contact types
	 * @param int[]    $mediaTypes   Media types that the contacts publish
	 *
	 * @return array<int, array{url: string, alias: string, name: string, id: int, pid: int, micro: string, thumb: string, network: string, about: string, addr: string, gsid: int|null}>
	 * @throws \Exception
	 */
	public function selectPublicForUser(int $uid, array $ids, array $contactTypes, array $mediaTypes): array
	{
		if (empty($ids) || empty($contactTypes)) {
			return [];
		}

		$condition = DBA::mergeConditions([
			'id'           => array_values($ids),
			'contact-type' => $contactTypes,
			'media-type'   => $mediaTypes,
			'network'      => [Protocol::DFRN, Protocol::ACTIVITYPUB],
			'blocked'      => false,
			'deleted'      => false,
		], ["NOT `id` IN (SELECT `cid` FROM `user-contact` WHERE `uid` = ? AND (`blocked` OR `ignored`))", $uid]);

		$fields   = ['id', 'url', 'addr', 'alias', 'name', 'micro', 'thumb', 'avatar', 'network', 'about', 'gsid'];
		$contacts = $this->database->selectToArray('account-view', $fields, $condition, ['order' => ['last-item' => true]]);

		return array_map(fn (array $contact): array => $this->format(array_merge($contact, ['pid' => $contact['id']])), $contacts);
	}

	/**
	 * Selects known public groups or channels that the user isn't subscribed to and hasn't blocked, ignored or requested
	 *
	 * @param int           $uid          User id
	 * @param string[]|null $platforms    Only contacts on these platforms, null for all platforms except video and blog platforms
	 * @param int           $gsid         Server id, 0 for all servers
	 * @param string        $search       Search term for name and description, all contacts if it is empty
	 * @param int[]         $subscribed   Public contact ids of the contacts that the user is subscribed to
	 * @param bool          $latestThread Sort by the newest thread of the contact instead of its last item
	 * @param int           $start        Offset
	 * @param int           $limit        Number of contacts
	 *
	 * @return array{0: array<int, array{id: int, url: string, addr: string, name: string, about: string, thumb: string, avatar: string, updated: string, gsid: ?int, manually-approve: int, latest: ?string}>, 1: int} Contacts and their total number
	 * @throws \Exception
	 */
	public function selectDiscoverable(int $uid, ?array $platforms, int $gsid, string $search, array $subscribed, bool $latestThread, int $start, int $limit): array
	{
		$condition = [
			"`contact`.`uid` = ? AND `contact`.`contact-type` = ? AND `contact`.`network` IN (?, ?)
				AND NOT `contact`.`blocked` AND NOT `contact`.`deleted` AND NOT `contact`.`archive` AND NOT `contact`.`failed` AND NOT `contact`.`unsearchable` AND NOT `gserver`.`blocked`",
			0,
			Contact::TYPE_COMMUNITY,
			Protocol::DFRN,
			Protocol::ACTIVITYPUB,
		];

		if ($platforms === null) {
			$condition = DBA::mergeConditions($condition, ["(`gserver`.`platform` IS NULL OR `gserver`.`platform` NOT IN (" . implode(', ', array_fill(0, count(self::EXCLUDED_PLATFORMS), '?')) . "))", ...self::EXCLUDED_PLATFORMS]);
		} else {
			$condition = DBA::mergeConditions($condition, ["`gserver`.`platform` IN (" . implode(', ', array_fill(0, count($platforms), '?')) . ")", ...$platforms]);
		}

		if ($gsid) {
			$condition = DBA::mergeConditions($condition, ["`contact`.`gsid` = ?", $gsid]);
		}

		if ($search !== '') {
			$like      = '%' . addcslashes($search, '\\%_') . '%';
			$condition = DBA::mergeConditions($condition, ["(`contact`.`name` LIKE ? OR `contact`.`about` LIKE ?)", $like, $like]);
		}

		if (!empty($subscribed)) {
			$condition = DBA::mergeConditions($condition, ["NOT `contact`.`id` IN (" . implode(', ', array_fill(0, count($subscribed), '?')) . ")", ...array_values($subscribed)]);
		}

		$condition = DBA::mergeConditions($condition, ["NOT `contact`.`id` IN (SELECT `cid` FROM `user-contact` WHERE `uid` = ? AND (`blocked` OR `ignored` OR `pending`))", $uid]);

		// The contact table is queried directly instead of "account-view" to be able to give the index hint.
		// The optimizer otherwise intersects the index with the one on "blocked", which covers nearly all public contacts and takes very long.
		$from = " FROM `contact` FORCE INDEX (`uid_contact-type`) LEFT JOIN `gserver` ON `gserver`.`id` = `contact`.`gsid`";

		// The last item of a channel also changes with comments and views, so the date of the newest thread is taken from the index.
		$latest = $latestThread ? "(SELECT MAX(`created`) FROM `post-thread-user` WHERE `uid` = 0 AND `owner-id` = `contact`.`id`)" : "`contact`.`last-item`";

		// The total is determined in the same scan, so that the matching contacts don't have to be loaded
		$where    = $condition;
		$contacts = $this->database->toArray($this->database->p(
			"SELECT `contact`.`id`, `contact`.`url`, `contact`.`addr`, `contact`.`name`, `contact`.`about`, `contact`.`thumb`, `contact`.`avatar`,
				`contact`.`updated`, `contact`.`gsid`, `contact`.`manually-approve`, " . $latest . " AS `latest`, COUNT(*) OVER () AS `total`" . $from . DBA::buildCondition($where) . "
				ORDER BY `latest` DESC LIMIT ? OFFSET ?",
			...$where,
			...[$limit, $start],
		));

		if (!empty($contacts)) {
			return [$contacts, (int) $contacts[0]['total']];
		}

		// Behind the last page the window function has no row to report the total
		$where = $condition;
		return [[], (int) ($this->database->fetchFirst("SELECT COUNT(*) AS `total`" . $from . DBA::buildCondition($where), ...$where)['total'] ?? 0)];
	}

	/**
	 * Counts unseen posts for the provided contact types.
	 *
	 * @return array<int, array{id: int, name: string, count: int}>
	 * @throws \Exception
	 */
	public function countUnseenItems(int $uid, array $contactTypes): array
	{
		if (empty($contactTypes)) {
			return [];
		}

		$typePlaceholders = implode(', ', array_fill(0, count($contactTypes), '?'));
		$parameters       = array_merge(
			[$uid, Protocol::DFRN, Protocol::ACTIVITYPUB],
			$contactTypes,
			[$uid],
		);

		$stmtContacts = $this->database->p(
			"SELECT `contact`.`id`, `contact`.`name`, COUNT(*) AS `count` FROM `contact`
				INNER JOIN `post-user` ON `post-user`.`contact-id` = `contact`.`id`
				WHERE `post-user`.`uid` = ? AND `post-user`.`unseen` AND `post-user`.`visible` AND NOT `post-user`.`deleted`
				AND `contact`.`network` IN (?, ?) AND `contact`.`contact-type` IN (" . $typePlaceholders . ")
				AND NOT `contact`.`blocked` AND NOT `contact`.`hidden`
				AND NOT `contact`.`pending` AND NOT `contact`.`archive`
				AND `contact`.`uid` = ?
				GROUP BY `contact`.`id`",
			...$parameters,
		);

		return $this->database->toArray($stmtContacts);
	}
}
