<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ActivityPub;

use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\User;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Test\FixtureTestCase;

class TransmitterTest extends FixtureTestCase
{
	private const GROUP_UID = 1042;

	private const MEMBER = 'https://friendica.local/profile/mutualcontact';

	private const NON_MEMBER = 'https://domain.tld/profile/remotecontact';

	protected function setUp(): void
	{
		parent::setUp();

		DI::cache()->delete(Transmitter::CACHEKEY_CONTACTS . 'followers:' . self::GROUP_UID);
	}

	public function testMemberGetsTheListAfterRequestsOfOthers(): void
	{
		self::assertArrayNotHasKey('first', $this->fetchFollowers(''));
		self::assertArrayNotHasKey('first', $this->fetchFollowers(self::NON_MEMBER));

		self::assertSame('https://friendica.local/followers/selfcontact?page=1', $this->fetchFollowers(self::MEMBER)['first'] ?? null);
	}

	public function testOthersDoNotGetTheListAfterTheRequestOfAMember(): void
	{
		self::assertArrayHasKey('first', $this->fetchFollowers(self::MEMBER));

		self::assertArrayNotHasKey('first', $this->fetchFollowers(self::NON_MEMBER));
		self::assertArrayNotHasKey('first', $this->fetchFollowers(''));
	}

	public function testOnlyMembersGetThePage(): void
	{
		self::assertArrayHasKey('orderedItems', $this->fetchFollowers(self::MEMBER, 1));
		self::assertArrayNotHasKey('orderedItems', $this->fetchFollowers(self::NON_MEMBER, 1));
	}

	public function testTheNumberOfContactsIsCached(): void
	{
		$cachekey = Transmitter::CACHEKEY_CONTACTS . 'followers:' . self::GROUP_UID;

		$followers = $this->fetchFollowers('');
		self::assertSame($followers, DI::cache()->get($cachekey));

		DI::cache()->set($cachekey, ['totalItems' => 23] + $followers);
		self::assertSame(23, $this->fetchFollowers(self::MEMBER)['totalItems']);
	}

	/**
	 * @return array{id: string, type: string, totalItems: int, first?: string, orderedItems?: string[]}
	 */
	private function fetchFollowers(string $requester, ?int $page = null): array
	{
		$owner = ['page-flags' => User::PAGE_FLAGS_PRVGROUP] + User::getOwnerDataById(self::GROUP_UID);

		return Transmitter::getContacts($owner, [Contact::FOLLOWER, Contact::FRIEND], 'followers', $page, $requester);
	}
}
