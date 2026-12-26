<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Worker\Contact;

use Friendica\Model\Contact;

/**
 * Block or ignore a single account of an imported blocklist for a user
 */
class ImportBlocklistEntry
{
	public const ACTION_BLOCK  = 'block';
	public const ACTION_IGNORE = 'ignore';

	/**
	 * @param int    $uid     User who imported the list
	 * @param string $address Handle or URL of the account
	 * @param string $action  One of the ACTION_* constants
	 */
	public static function execute(int $uid, string $address, string $action): void
	{
		$selfId = Contact::getPublicIdByUserId($uid);
		if (!$selfId) {
			return;
		}

		$cid = Contact::getIdForURL($address);
		if (!$cid) {
			return;
		}

		if ($cid === (int) $selfId) {
			return;
		}

		switch ($action) {
			case self::ACTION_BLOCK:
				// Blocking again would send another block message to the remote server
				if (!Contact\User::isBlocked($cid, $uid)) {
					Contact\User::setBlocked($cid, $uid, true);
				}
				break;
			case self::ACTION_IGNORE:
				Contact\User::setIgnored($cid, $uid, true);
				break;
			default:
				throw new \InvalidArgumentException('Unknown blocklist action: ' . $action);
		}
	}
}
