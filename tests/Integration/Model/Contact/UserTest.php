<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Contact;

use Friendica\Model\Contact\User;
use Friendica\Test\FixtureTestCase;

class UserTest extends FixtureTestCase
{
	private const UID = 1042;

	// User contact and public contact of the same account in the fixture
	private const USER_CONTACT   = 3044;
	private const PUBLIC_CONTACT = 3045;

	protected function setUp(): void
	{
		parent::setUp();

		User::resetIsBlockedCache();
	}

	public function testIsBlockedCacheIsInvalidatedForTheOtherContactId(): void
	{
		self::assertFalse(User::isIsBlocked(self::USER_CONTACT, self::UID));

		User::setIsBlocked(self::PUBLIC_CONTACT, self::UID, true);

		self::assertTrue(User::isIsBlocked(self::USER_CONTACT, self::UID));
	}
}
