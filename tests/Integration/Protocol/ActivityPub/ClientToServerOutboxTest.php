<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ActivityPub;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Circle;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\User;
use Friendica\Protocol\ActivityPub\ClientToServer;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ClientToServerOutboxTest extends FixtureTestCase
{
	private const UID     = 1042;
	private const CONTACT = 3046; // mutualcontact
	private const POST_ID = 1501;

	private const FOLLOWER = 'https://friendica.local/profile/mutualcontact';

	/**
	 * @return array<string, array{string, int, string, bool}>
	 */
	public static function dataOutbox(): array
	{
		return [
			'follower, public post'         => [self::FOLLOWER, Item::PUBLIC, '', true],
			'follower, post for followers'  => [self::FOLLOWER, Item::PRIVATE, '<' . Circle::FOLLOWERS . '>', true],
			'follower, other private post'  => [self::FOLLOWER, Item::PRIVATE, '', false],
			'anonymous, public post'        => ['', Item::PUBLIC, '', true],
			'anonymous, post for followers' => ['', Item::PRIVATE, '<' . Circle::FOLLOWERS . '>', false],
		];
	}

	#[DataProvider('dataOutbox')]
	public function testOutbox(string $requester, int $private, string $allow_gid, bool $expected): void
	{
		DBA::update('contact', ['rel' => Contact::FOLLOWER], ['id' => self::CONTACT]);

		// The follower always has a permission set, independent from the one of the post
		DI::permissionSet()->selectOrCreate(DI::permissionSetFactory()->createFromString(self::UID, '', '<' . Circle::FOLLOWERS . '>'));
		$permissionSet = DI::permissionSet()->selectOrCreate(DI::permissionSetFactory()->createFromString(self::UID, '', $allow_gid));
		DBA::update('post-user', ['private' => $private, 'psid' => $permissionSet->id], ['id' => self::POST_ID]);

		$outbox = ClientToServer::getOutbox(User::getOwnerDataById(self::UID), 0, 1, null, $requester);

		self::assertSame($expected, str_contains((string) json_encode($outbox['orderedItems']), 'Parent status'));
	}
}
