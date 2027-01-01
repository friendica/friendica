<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ActivityPub;

use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\User;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class TransmitterGroupMembersTest extends FixtureTestCase
{
	private const GROUP_UID = 1042;

	private const REQUESTER = 'https://friendica.local/profile/mutualcontact';

	/**
	 * @return array<string, array{array<string, bool|int>, bool}>
	 */
	public static function dataRequester(): array
	{
		return [
			'follower'            => [['rel' => Contact::FOLLOWER], true],
			'friend'              => [['rel' => Contact::FRIEND], true],
			'hidden follower'     => [['rel' => Contact::FOLLOWER, 'hidden' => true], true],
			'unconfirmed request' => [['rel' => Contact::FOLLOWER, 'pending' => true], false],
			'blocked follower'    => [['rel' => Contact::FOLLOWER, 'blocked' => true], false],
			'only followed'       => [['rel' => Contact::SHARING], false],
			'no relationship'     => [['rel' => Contact::NOTHING], false],
		];
	}

	/**
	 * @param array<string, bool|int> $fields
	 */
	#[DataProvider('dataRequester')]
	public function testOnlyConfirmedMembersGetTheList(array $fields, bool $expected): void
	{
		$condition = ['uid' => self::GROUP_UID, 'nurl' => 'http://friendica.local/profile/mutualcontact'];
		self::assertTrue(DBA::exists('contact', $condition));
		DBA::update('contact', $fields + ['pending' => false, 'blocked' => false], $condition);

		$owner = ['page-flags' => User::PAGE_FLAGS_PRVGROUP] + User::getOwnerDataById(self::GROUP_UID);
		$page  = Transmitter::getContacts($owner, [Contact::FOLLOWER, Contact::FRIEND], 'followers', 1, self::REQUESTER);

		self::assertSame($expected, array_key_exists('orderedItems', $page));
	}
}
