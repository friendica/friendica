<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Relationship\FriendSuggest\Factory;

use Friendica\Base\BaseFactory;
use Friendica\Base\Capabilities\ICanCreateFromTableRow;
use Friendica\Feature\Relationship\FriendSuggest\Entity;

class FriendSuggest extends BaseFactory implements ICanCreateFromTableRow
{
	/**
	 * @inheritDoc
	 */
	public function createFromTableRow(array $row): Entity\FriendSuggest
	{
		return new Entity\FriendSuggest(
			$row['uid']     ?? 0,
			$row['cid']     ?? 0,
			$row['name']    ?? '',
			$row['url']     ?? '',
			$row['request'] ?? '',
			$row['photo']   ?? '',
			$row['note']    ?? '',
			new \DateTime($row['created'] ?? 'now', new \DateTimeZone('UTC')),
			$row['id'] ?? null,
		);
	}

	public function createNew(
		int $uid,
		int $cid,
		string $name = '',
		string $url = '',
		string $request = '',
		string $photo = '',
		string $note = '',
	): Entity\FriendSuggest {
		return $this->createFromTableRow([
			'uid'     => $uid,
			'cid'     => $cid,
			'name'    => $name,
			'url'     => $url,
			'request' => $request,
			'photo'   => $photo,
			'note'    => $note,
		]);
	}

	public function createEmpty(int $id): Entity\FriendSuggest
	{
		return $this->createFromTableRow(['id' => $id]);
	}
}
