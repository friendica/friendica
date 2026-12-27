<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ActivityPub;

use Friendica\Database\DBA;
use Friendica\Model\User;
use Friendica\Protocol\ActivityPub\ClientToServer;
use Friendica\Test\FixtureTestCase;

class ClientToServerTest extends FixtureTestCase
{
	private const OWNER_UID  = 1042;
	private const CONTACT_ID = 3046; // mutualcontact of the owner
	private const CIRCLE_ID  = 702;
	private const REQUESTER  = 'https://friendica.local/profile/mutualcontact';

	public function testUnconfirmedRequestGetsThePublicOutbox(): void
	{
		DBA::update('contact', ['pending' => true], ['id' => self::CONTACT_ID]);
		DBA::insert('group_member', ['gid' => self::CIRCLE_ID, 'contact-id' => self::CONTACT_ID]);
		DBA::insert('permissionset', ['uid' => self::OWNER_UID, 'allow_cid' => '', 'allow_gid' => '<' . self::CIRCLE_ID . '>', 'deny_cid' => '', 'deny_gid' => '']);

		$owner  = User::getOwnerDataById(self::OWNER_UID);
		$public = ClientToServer::getOutbox($owner, 0, 1);

		self::assertNotEmpty($public['orderedItems']);
		self::assertSame($public, ClientToServer::getOutbox($owner, 0, 1, null, self::REQUESTER));
	}
}
