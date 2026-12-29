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

	protected function setUp(): void
	{
		parent::setUp();

		User::resetIsBlockedCache();
	}

	public function testIsBlockedCacheIsInvalidatedForTheOtherContactId(): void
	{
		// 3044 is the user contact, 3045 the public contact of the same account
		self::assertFalse(User::isIsBlocked(3044, self::UID));

		User::setIsBlocked(3045, self::UID, true);

		self::assertTrue(User::isIsBlocked(3044, self::UID));
	}
}
