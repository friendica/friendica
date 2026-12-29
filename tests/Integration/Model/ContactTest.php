<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model;

use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Contact\User;
use Friendica\Test\FixtureTestCase;

class ContactTest extends FixtureTestCase
{
	private const UID = 1042;

	// Public contact of the fixture that is the author of the threads 1 and 3
	private const AUTHOR = 3043;

	// Public contact of the fixture that is the author of the threads 6 and 7
	private const OTHER_AUTHOR = 3045;

	protected function setUp(): void
	{
		parent::setUp();

		User::resetIsBlockedCache();

		DI::dba()->update('post-thread-user', ['created' => '2026-10-01 10:00:00'], ['uri-id' => 20001, 'uid' => 0]);
		DI::dba()->update('post-thread-user', ['created' => '2026-10-02 10:00:00'], ['uri-id' => 20003, 'uid' => 0]);
		DI::dba()->update('post-thread-user', ['created' => '2026-10-03 10:00:00'], ['uri-id' => 20006, 'uid' => 0]);
	}

	public function testAllThreadsAreNewerThanAnOldDate(): void
	{
		self::assertSame(2, Contact::countNewThreadsFromId(self::AUTHOR, self::UID, '2026-09-01 00:00:00'));
	}

	public function testOnlyThreadsAfterTheGivenDateAreCounted(): void
	{
		self::assertSame(1, Contact::countNewThreadsFromId(self::AUTHOR, self::UID, '2026-10-01 10:00:00'));
		self::assertSame(0, Contact::countNewThreadsFromId(self::AUTHOR, self::UID, '2026-10-02 10:00:00'));
	}

	public function testThreadsOfOtherContactsAreNotCounted(): void
	{
		self::assertSame(2, Contact::countNewThreadsFromId(self::AUTHOR, self::UID, '2026-09-01 00:00:00'));
		self::assertSame(1, Contact::countNewThreadsFromId(self::OTHER_AUTHOR, self::UID, '2026-09-01 00:00:00'));
	}

	public function testUnknownContactHasNoThreads(): void
	{
		self::assertSame(0, Contact::countNewThreadsFromId(9999, self::UID, '2026-09-01 00:00:00'));
	}

	public function testNothingIsCountedWhenTheContactHasBlockedTheUser(): void
	{
		DI::dba()->insert('user-contact', ['cid' => self::AUTHOR, 'uid' => self::UID, 'is-blocked' => true]);
		User::resetIsBlockedCache();

		self::assertSame(0, Contact::countNewThreadsFromId(self::AUTHOR, self::UID, '2026-09-01 00:00:00'));
	}

	public function testOwnPublicContactIsSelf(): void
	{
		self::assertTrue(Contact::isSelf(Contact::getPublicIdByUserId(self::UID), self::UID));
	}

	public function testOtherContactIsNotSelf(): void
	{
		self::assertFalse(Contact::isSelf(self::AUTHOR, self::UID));
	}

	public function testNothingIsSelfWithoutContactOrUser(): void
	{
		self::assertFalse(Contact::isSelf(0, self::UID));
		self::assertFalse(Contact::isSelf(self::AUTHOR, 0));
	}

	public function testUnknownContactHasNoPosts(): void
	{
		self::assertSame('', Contact::getActivitiesFromId(9999, self::UID));
		self::assertSame('', Contact::getResharesFromId(9999, self::UID));
		self::assertSame('', Contact::getQuotesFromId(9999, self::UID));
		self::assertSame('', Contact::getThreadsFromId(9999, self::UID, 0, 0, [], true));
	}

	public function testBlockedUserSeesNoPosts(): void
	{
		DI::dba()->insert('user-contact', ['cid' => self::AUTHOR, 'uid' => self::UID, 'is-blocked' => true]);
		User::resetIsBlockedCache();

		$message = DI::l10n()->t('%s has blocked you', Contact::getById(self::AUTHOR, ['name'])['name']);

		self::assertStringContainsString($message, Contact::getActivitiesFromId(self::AUTHOR, self::UID));
		self::assertStringContainsString($message, Contact::getResharesFromId(self::AUTHOR, self::UID));
		self::assertStringContainsString($message, Contact::getQuotesFromId(self::AUTHOR, self::UID));
		self::assertStringContainsString($message, Contact::getThreadsFromId(self::AUTHOR, self::UID, 0, 0, [], true));
	}
}
