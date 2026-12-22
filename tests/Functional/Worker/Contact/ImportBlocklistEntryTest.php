<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Worker\Contact;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Test\FixtureTestCase;
use Friendica\Worker\Contact\ImportBlocklistEntry;
use PHPUnit\Framework\Attributes\DataProvider;

final class ImportBlocklistEntryTest extends FixtureTestCase
{
	// Ids of api.fixture.php
	private const UID            = 1042;
	private const SELF_PUBLIC    = 3048;
	private const FRIEND_USER    = 3044;
	private const FRIEND_PUBLIC  = 3045;
	private const REMOTE_PUBLIC  = 3049;
	private const FRIEND_ADDRESS = 'friendcontact@friendica.local';
	private const REMOTE_ADDRESS = 'remotecontact@domain.tld';

	protected function setUp(): void
	{
		parent::setUp();

		// Keeps the lookup of the contacts away from the network
		DBA::update('contact', ['next-update' => '2100-01-01 00:00:00'], ['uid' => 0]);
	}

	/** @return array<string, array{string}> */
	public static function addresses(): array
	{
		return [
			'handle' => [self::REMOTE_ADDRESS],
			'url'    => ['https://domain.tld/profile/remotecontact'],
		];
	}

	#[DataProvider('addresses')]
	public function testBlocksAccount(string $address): void
	{
		ImportBlocklistEntry::execute(self::UID, $address, ImportBlocklistEntry::ACTION_BLOCK);

		self::assertTrue(Contact\User::isBlocked(self::REMOTE_PUBLIC, self::UID));
		self::assertFalse(Contact\User::isIgnored(self::REMOTE_PUBLIC, self::UID));
		self::assertSame(1, $this->countBlockMessages());
	}

	public function testBlockIsOnlySetForTheUser(): void
	{
		ImportBlocklistEntry::execute(self::UID, self::REMOTE_ADDRESS, ImportBlocklistEntry::ACTION_BLOCK);

		self::assertFalse(Contact::isBlocked(self::REMOTE_PUBLIC));
		self::assertFalse(DBA::exists('user-contact', ["`cid` = ? AND `uid` != ? AND `blocked`", self::REMOTE_PUBLIC, self::UID]));
	}

	public function testBlockedAccountIsNotBlockedAgain(): void
	{
		Contact\User::setBlocked(self::REMOTE_PUBLIC, self::UID, true, true);

		ImportBlocklistEntry::execute(self::UID, self::REMOTE_ADDRESS, ImportBlocklistEntry::ACTION_BLOCK);

		self::assertSame(0, $this->countBlockMessages());
	}

	public function testIgnoreKeepsTheRelationship(): void
	{
		ImportBlocklistEntry::execute(self::UID, self::FRIEND_ADDRESS, ImportBlocklistEntry::ACTION_IGNORE);

		self::assertTrue(Contact\User::isIgnored(self::FRIEND_PUBLIC, self::UID));
		self::assertFalse(Contact\User::isBlocked(self::FRIEND_PUBLIC, self::UID));
		self::assertSame(Contact::SHARING, (int) Contact::getById(self::FRIEND_USER, ['rel'])['rel']);
	}

	public function testOwnAccountIsSkipped(): void
	{
		ImportBlocklistEntry::execute(self::UID, 'selfcontact@friendica.local', ImportBlocklistEntry::ACTION_BLOCK);

		self::assertFalse(Contact\User::isBlocked(self::SELF_PUBLIC, self::UID));
		self::assertSame(0, $this->countBlockMessages());
	}

	public function testUnknownUserIsSkipped(): void
	{
		ImportBlocklistEntry::execute(9999, self::REMOTE_ADDRESS, ImportBlocklistEntry::ACTION_BLOCK);

		self::assertFalse(DBA::exists('user-contact', ['uid' => 9999]));
	}

	public function testUnreachableAccountIsSkipped(): void
	{
		// Accounts of blocked servers are never requested
		DI::config()->set('system', 'blocklist', [['domain' => 'blocked.example', 'reason' => 'test']]);

		ImportBlocklistEntry::execute(self::UID, 'alice@blocked.example', ImportBlocklistEntry::ACTION_BLOCK);

		self::assertSame(0, $this->countBlockMessages());
	}

	public function testUnknownActionIsRejected(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		ImportBlocklistEntry::execute(self::UID, self::REMOTE_ADDRESS, 'follow');
	}

	private function countBlockMessages(): int
	{
		return DI::dba()->count('workerqueue', ['command' => 'Contact\Block']);
	}
}
