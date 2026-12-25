<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker\Contact;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Queue\Worker;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\User;

class RevokeFollow
{
	public const WORKER_DEFER_LIMIT = 5;

	/**
	 * Issue asynchronous follow revocation message to remote servers.
	 * The local relationship has already been updated, so we can't use the user-specific contact
	 *
	 * @param int $cid Target public contact id
	 * @param int $uid Source local user id
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function execute(int $cid, int $uid)
	{
		$ucid = Contact::getUserContactId($cid, $uid);
		if (!$ucid) {
			return;
		}

		$contact = Contact::getById($ucid);
		if (empty($contact)) {
			return;
		}

		$owner = User::getOwnerDataById($uid, false);
		if (empty($owner)) {
			return;
		}

		if (!Protocol::revokeFollow($contact, $owner)) {
			if (!Worker::defer(self::WORKER_DEFER_LIMIT)) {
				Contact::removeFollower($contact);
			}
		} else {
			Contact::removeFollower($contact);
		}
	}
}
