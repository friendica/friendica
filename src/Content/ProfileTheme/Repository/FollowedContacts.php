<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\Repository;

use Friendica\Core\Protocol;
use Friendica\Database\Database;
use Friendica\Model\Contact;

/**
 * Reads the contacts that the owner of a blog follows, with the same restrictions as on the profile page.
 */
final readonly class FollowedContacts
{
	private const MAX_CONTACTS = 30;

	public function __construct(private Database $db) {}

	/**
	 * @return array[] Contacts with the latest activity first
	 */
	public function select(int $uid): array
	{
		return $this->db->selectToArray('contact', ['id', 'name', 'nick', 'url'], [
			'uid'     => $uid,
			'rel'     => [Contact::SHARING, Contact::FRIEND],
			'network' => [Protocol::ACTIVITYPUB, Protocol::DFRN, Protocol::DIASPORA],
			'blocked' => false,
			'pending' => false,
			'hidden'  => false,
			'archive' => false,
			'failed'  => false,
			'self'    => false,
		], ['order' => ['last-item' => true], 'limit' => self::MAX_CONTACTS]);
	}
}
