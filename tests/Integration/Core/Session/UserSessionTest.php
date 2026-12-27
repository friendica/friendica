<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Core\Session;

use Friendica\Core\Session\Model\UserSession;
use Friendica\Core\Session\Type\ArraySession;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class UserSessionTest extends FixtureTestCase
{
	private const OWNER_UID = 1042;

	private const CONTACT_ID = 3046; // mutualcontact of the owner

	/**
	 * @return array<string, array{array<string, bool|int>, int}>
	 */
	public static function dataVisitor(): array
	{
		return [
			'follower'                   => [['rel' => Contact::FOLLOWER], self::CONTACT_ID],
			'friend'                     => [['rel' => Contact::FRIEND], self::CONTACT_ID],
			'unconfirmed request'        => [['rel' => Contact::FOLLOWER, 'pending' => true], 0],
			'unconfirmed, also followed' => [['rel' => Contact::FRIEND, 'pending' => true], 0],
			'only followed'              => [['rel' => Contact::SHARING], 0],
		];
	}

	/**
	 * @param array<string, bool|int> $fields
	 */
	#[DataProvider('dataVisitor')]
	public function testRemoteContactOfAVisitor(array $fields, int $expected): void
	{
		$this->setContact($fields);

		$session = new UserSession(new ArraySession(['authenticated' => 1]));
		$session->setVisitorsContacts('https://friendica.local/profile/mutualcontact');

		self::assertSame($expected, $session->getRemoteContactID(self::OWNER_UID));
	}

	/**
	 * @return array<string, array{array<string, bool|int>, int}>
	 */
	public static function dataLocalUser(): array
	{
		return [
			'follower'            => [['rel' => Contact::FOLLOWER], self::CONTACT_ID],
			'only followed'       => [['rel' => Contact::SHARING], self::CONTACT_ID],
			'unconfirmed request' => [['rel' => Contact::FOLLOWER, 'pending' => true], 0],
		];
	}

	/**
	 * @param array<string, bool|int> $fields
	 */
	#[DataProvider('dataLocalUser')]
	public function testRemoteContactOfALocalUser(array $fields, int $expected): void
	{
		$this->setContact($fields);

		$session = new UserSession(new ArraySession(['authenticated' => 1, 'uid' => 1, 'my_address' => 'mutualcontact@friendica.local']));

		self::assertSame($expected, $session->getRemoteContactID(self::OWNER_UID));
	}

	/**
	 * @param array<string, bool|int> $fields
	 */
	private function setContact(array $fields): void
	{
		self::assertTrue(DBA::exists('contact', ['id' => self::CONTACT_ID, 'uid' => self::OWNER_UID]));
		DBA::update('contact', $fields + ['pending' => false], ['id' => self::CONTACT_ID]);
	}
}
