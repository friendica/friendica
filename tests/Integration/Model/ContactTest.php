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

	// Threads of the fixture: two of the author and one of the other author
	private const FIRST_THREAD  = 20001;
	private const SECOND_THREAD = 20003;
	private const OTHER_THREAD  = 20006;

	private const UNKNOWN_CONTACT = 9999;

	protected function setUp(): void
	{
		parent::setUp();

		User::resetIsBlockedCache();

		DI::dba()->update('post-thread-user', ['created' => '2026-10-01 10:00:00'], ['uri-id' => self::FIRST_THREAD, 'uid' => 0]);
		DI::dba()->update('post-thread-user', ['created' => '2026-10-02 10:00:00'], ['uri-id' => self::SECOND_THREAD, 'uid' => 0]);
		DI::dba()->update('post-thread-user', ['created' => '2026-10-03 10:00:00'], ['uri-id' => self::OTHER_THREAD, 'uid' => 0]);
	}

	private function block(): void
	{
		DI::dba()->insert('user-contact', ['cid' => self::AUTHOR, 'uid' => self::UID, 'is-blocked' => true]);
		User::resetIsBlockedCache();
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
		self::assertSame(0, Contact::countNewThreadsFromId(self::UNKNOWN_CONTACT, self::UID, '2026-09-01 00:00:00'));
	}

	public function testNothingIsCountedWhenTheContactHasBlockedTheUser(): void
	{
		$this->block();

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
		self::assertSame('', Contact::getActivitiesFromId(self::UNKNOWN_CONTACT, self::UID));
		self::assertSame('', Contact::getResharesFromId(self::UNKNOWN_CONTACT, self::UID));
		self::assertSame('', Contact::getQuotesFromId(self::UNKNOWN_CONTACT, self::UID));
		self::assertSame('', Contact::getThreadsFromId(self::UNKNOWN_CONTACT, self::UID, 0, 0, [], true));
	}

	public function testBlockedUserSeesNoPosts(): void
	{
		$this->block();

		$message = DI::l10n()->t('%s has blocked you', Contact::getById(self::AUTHOR, ['name'])['name']);

		self::assertStringContainsString($message, Contact::getActivitiesFromId(self::AUTHOR, self::UID));
		self::assertStringContainsString($message, Contact::getResharesFromId(self::AUTHOR, self::UID));
		self::assertStringContainsString($message, Contact::getQuotesFromId(self::AUTHOR, self::UID));
		self::assertStringContainsString($message, Contact::getThreadsFromId(self::AUTHOR, self::UID, 0, 0, [], true));
	}
}
