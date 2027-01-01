<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Factory\Api\Twitter;

use Friendica\DI;
use Friendica\Factory\Api\Twitter\User;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Test\ApiTestCase;
use Friendica\Test\FixtureTestCase;

class UserTest extends FixtureTestCase
{
	/**
	 * Assert that an user array contains expected keys.
	 *
	 * @return void
	 */
	protected function assertSelfUser(array $user)
	{
		self::assertEquals(ApiTestCase::SELF_USER['id'], $user['id']);
		self::assertEquals(ApiTestCase::SELF_USER['uid'], $user['uid']);
		self::assertEquals(ApiTestCase::SELF_USER['cid'], $user['cid']);
		self::assertEquals('DFRN', $user['location']);
		self::assertEquals(ApiTestCase::SELF_USER['name'], $user['name']);
		self::assertEquals(ApiTestCase::SELF_USER['nick'], $user['screen_name']);
		self::assertTrue($user['verified']);
	}

	public function testCreateFromUserId(): void
	{
		$user = (new User(DI::logger(), DI::twitterStatus()))
			->createFromUserId(ApiTestCase::SELF_USER['uid'])
			->toArray();

		$this->assertSelfUser($user);
	}

	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testCreateFromUserIdWithFrioSchema(): void
	{
		$this->markTestIncomplete('Needs missing fields for profile colors at API User object first.');

		/*
		DI::pConfig()->set(ApiTestCase::SELF_USER['uid'], 'frio', 'schema', 'red');

		$userFactory = new User(DI::logger(), DI::twitterStatus());
		$user        = $userFactory->createFromUserId(ApiTestCase::SELF_USER['uid']);

		$this->assertSelfUser($user->toArray());
		self::assertEquals('708fa0', $user['profile_sidebar_fill_color']);
		self::assertEquals('6fdbe8', $user['profile_link_color']);
		self::assertEquals('ededed', $user['profile_background_color']);
		*/
	}

	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testCreateFromUserIdWithEmptyFrioSchema(): void
	{
		$this->markTestIncomplete('Needs missing fields for profile colors at API User object first.');

		/*
		DI::pConfig()->set(ApiTestCase::SELF_USER['uid'], 'frio', 'schema', '---');

		$userFactory = new User(DI::logger(), DI::twitterStatus());
		$user        = $userFactory->createFromUserId(ApiTestCase::SELF_USER['uid']);

		$this->assertSelfUser($user->toArray());
		self::assertEquals('708fa0', $user['profile_sidebar_fill_color']);
		self::assertEquals('6fdbe8', $user['profile_link_color']);
		self::assertEquals('ededed', $user['profile_background_color']);
		*/
	}

	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testCreateFromUserIdWithCustomFrioSchema(): void
	{
		$this->markTestIncomplete('Needs missing fields for profile colors at API User object first.');

		/*
		DI::pConfig()->set(ApiTestCase::SELF_USER['uid'], 'frio', 'schema', '---');
		DI::pConfig()->set(ApiTestCase::SELF_USER['uid'], 'frio', 'nav_bg', '#123456');
		DI::pConfig()->set(ApiTestCase::SELF_USER['uid'], 'frio', 'link_color', '#123456');
		DI::pConfig()->set(ApiTestCase::SELF_USER['uid'], 'frio', 'background_color', '#123456');

		$userFactory = new User(DI::logger(), DI::twitterStatus());
		$user        = $userFactory->createFromUserId(ApiTestCase::SELF_USER['uid']);

		$this->assertSelfUser($user->toArray());
		self::assertEquals('123456', $user['profile_sidebar_fill_color']);
		self::assertEquals('123456', $user['profile_link_color']);
		self::assertEquals('123456', $user['profile_background_color']);
		*/
	}

	public function testCreateFromUserIdWithUnknownId(): void
	{
		$this->expectException(NotFoundException::class);

		$user = (new User(DI::logger(), DI::twitterStatus()))
			->createFromUserId(-1)
			->toArray();
	}

	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testUserWithUnallowedUser(): void
	{
		self::markTestIncomplete('Needs BasicAuth as dynamic method for overriding first');

		// self::assertEquals(false, api_user());
	}
}
