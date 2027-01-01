<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\ProfileTheme\Repository;

use Friendica\Content\ProfileTheme\Repository\FollowedContacts;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

class FollowedContactsTest extends FixtureTestCase
{
	private const UID     = 1042; // Local user from api.fixture.php.
	private const SHARING = 3044;
	private const FRIEND  = 3046;

	public function testOnlyVisibleContactsAreSelected(): void
	{
		// The state is unknown in the fixture, only contacts without a failed connection are displayed
		DI::dba()->update('contact', ['failed' => false], ['uid' => self::UID]);

		$contacts = new FollowedContacts(DI::dba());

		$ids = array_column($contacts->select(self::UID), 'id');
		self::assertContains(self::SHARING, $ids);
		self::assertContains(self::FRIEND, $ids);
		self::assertNotContains(3042, $ids);

		DI::dba()->update('contact', ['hidden' => true], ['id' => self::FRIEND]);
		self::assertNotContains(self::FRIEND, array_column($contacts->select(self::UID), 'id'));
	}
}
