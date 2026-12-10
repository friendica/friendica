<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Exception;
use Friendica\Delivery\Api\Object\Mastodon\Relationship as RelationshipEntity;
use Friendica\Base\BaseFactory;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\Contact\UserContact;

class Relationship extends BaseFactory
{
	/**
	 * @param int $contactId Contact ID (public or user contact)
	 * @param int $uid User ID
	 *
	 * @return RelationshipEntity
	 * @throws Exception
	 */
	public function createFromContactId(int $contactId, int $uid): RelationshipEntity
	{
		$cdata = Contact::getPublicAndUserContactID($contactId, $uid);
		$pcid  = !empty($cdata['public']) ? $cdata['public'] : $contactId;
		$cid   = !empty($cdata['user']) ? $cdata['user'] : $contactId;

		$contact = Contact::getById($cid);
		if (!$contact) {
			$this->logger->warning('Target contact not found', ['contactId' => $contactId, 'uid' => $uid, 'pcid' => $pcid, 'cid' => $cid]);
			throw new NotFoundException('Contact not found.');
		}

		return new RelationshipEntity(
			$pcid,
			$contact,
			UserContact::isBlocked($cid, $uid),
			UserContact::isIgnored($cid, $uid),
			UserContact::isIsBlocked($cid, $uid),
		);
	}
}
