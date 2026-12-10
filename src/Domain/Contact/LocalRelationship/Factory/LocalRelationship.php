<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Contact\LocalRelationship\Factory;

use Friendica\Base\BaseFactory;
use Friendica\Base\Capabilities\ICanCreateFromTableRow;
use Friendica\Domain\Contact\LocalRelationship\Entity;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Contact;

class LocalRelationship extends BaseFactory implements ICanCreateFromTableRow
{
	/**
	 * @inheritDoc
	 */
	public function createFromTableRow(array $row): Entity\LocalRelationship
	{
		return new Entity\LocalRelationship(
			$row['uid'],
			$row['cid'],
			$row['blocked']                   ?? false,
			$row['ignored']                   ?? false,
			$row['collapsed']                 ?? false,
			$row['hidden']                    ?? false,
			$row['pending']                   ?? false,
			$row['rel']                       ?? Contact::NOTHING,
			$row['info']                      ?? '',
			$row['notify_new_posts']          ?? Contact::NOTIFY_NEW_POSTS_NONE,
			$row['remote_self']               ?? Entity\LocalRelationship::MIRROR_DEACTIVATED,
			$row['fetch_further_information'] ?? Entity\LocalRelationship::FFI_NONE,
			$row['ffi_keyword_denylist']      ?? '',
			$row['hub-verify']                ?? '',
			$row['protocol']                  ?? Protocol::PHANTOM,
			$row['rating']                    ?? null,
			$row['priority']                  ?? 0,
		);
	}
}
