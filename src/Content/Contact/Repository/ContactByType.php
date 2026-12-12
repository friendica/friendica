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

/**
 * Read repository for user contacts grouped by contact type.
 */
class ContactByType
{
	private const FIELDS = ['id', 'pid', 'url', 'addr', 'alias', 'name', 'micro', 'thumb', 'avatar', 'network', 'uid', 'about', 'gsid'];

	public function __construct(private readonly Database $database) {}

	/**
	 * Selects visible user contacts for the provided contact types.
	 *
	 * @param string[]|null $platforms Only contacts on these platforms, null for all platforms except video and blog platforms
	 *
	 * @return array<int, array{url: string, alias: string, name: string, id: int, pid: int, micro: string, thumb: string, network: string, about: string, addr: string, gsid: int|null}>
	 * @throws \Exception
	 */
	public function selectForUser(int $uid, array $contactTypes, bool $lastItem, bool $showHidden = true, bool $showPrivate = false, ?array $platforms = null): array
	{
		if (empty($contactTypes)) {
			return [];
		}

		$params = ['order' => $lastItem ? ['last-item' => true] : ['name']];

		$condition = [
			'contact-type' => $contactTypes,
			'network'      => [Protocol::DFRN, Protocol::ACTIVITYPUB],
			'uid'          => $uid,
			'blocked'      => false,
			'pending'      => false,
			'archive'      => false,
		];

		if ($platforms === null) {
			$condition = DBA::mergeConditions($condition, ["`platform` NOT IN (?, ?)", 'peertube', 'wordpress']);
		} else {
			$condition = DBA::mergeConditions($condition, ['platform' => $platforms]);
		}

		if (!$showPrivate) {
			$condition = DBA::mergeConditions($condition, ['manually-approve' => false]);
		}

		if (!$showHidden) {
			$condition = DBA::mergeConditions($condition, ['hidden' => false]);
		}

		$contacts = $this->database->selectToArray('account-user-view', self::FIELDS, $condition, $params);
		foreach ($contacts as $key => $contact) {
			$contacts[$key] = [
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

		return $contacts;
	}

	/**
	 * Selects public contacts that the user isn't directly connected with, in the format of selectForUser().
	 * Contacts that the user has blocked or ignored are left out.
	 *
	 * @param int      $uid          User id
	 * @param int[]    $ids          Public contact ids
	 * @param int[]    $contactTypes Contact types
	 * @param string[] $platforms    Platforms
	 *
	 * @return array<int, array{url: string, alias: string, name: string, id: int, pid: int, micro: string, thumb: string, network: string, about: string, addr: string, gsid: int|null}>
	 * @throws \Exception
	 */
	public function selectPublicForUser(int $uid, array $ids, array $contactTypes, array $platforms): array
	{
		if (empty($ids) || empty($contactTypes)) {
			return [];
		}

		$condition = DBA::mergeConditions([
			'id'           => array_values($ids),
			'contact-type' => $contactTypes,
			'platform'     => $platforms,
			'network'      => [Protocol::DFRN, Protocol::ACTIVITYPUB],
			'blocked'      => false,
			'deleted'      => false,
		], ["NOT `id` IN (SELECT `cid` FROM `user-contact` WHERE `uid` = ? AND (`blocked` OR `ignored`))", $uid]);

		$fields   = ['id', 'url', 'addr', 'alias', 'name', 'micro', 'thumb', 'avatar', 'network', 'about', 'gsid'];
		$contacts = $this->database->selectToArray('account-view', $fields, $condition, ['order' => ['last-item' => true]]);
		foreach ($contacts as $key => $contact) {
			$contacts[$key] = [
				'url'     => $contact['url'],
				'addr'    => $contact['addr'],
				'alias'   => $contact['alias'],
				'name'    => $contact['name'],
				'id'      => $contact['id'],
				'pid'     => $contact['id'],
				'micro'   => $contact['micro'],
				'thumb'   => $contact['thumb'],
				'network' => $contact['network'],
				'about'   => $contact['about'] ?? '',
				'gsid'    => $contact['gsid'],
			];
		}

		return $contacts;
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
