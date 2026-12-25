<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Contact;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Contact\FollowTargetCheck;
use Friendica\Base\App\EarlyExitException;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Delivery\Module\Contact\Follow;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

final class FollowTest extends FixtureTestCase
{
	private const UID = 1042;

	// friendcontact of the user
	private const CONTACT = 3044;

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);

		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('contact_follow');
	}

	protected function tearDown(): void
	{
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	private function module(FollowTargetCheck $check): Follow
	{
		return $this->dice->create(Follow::class, [$check, $_SERVER, []]);
	}

	/**
	 * @return array Decoded JSON response
	 */
	private function follow(string $url, string $target, ?FollowTargetCheck $check = null): array
	{
		$module = $this->module($check ?? $this->dice->create(FollowTargetCheck::class));

		try {
			(new ReflectionMethod($module, 'post'))->invoke($module, ['follow-url' => $url, 'target' => $target, 'format' => 'json']);
		} catch (EarlyExitException $e) {
			return json_decode((string) $e->getResponse()->getBody(), true);
		}

		self::fail('The module should end the request');
	}

	public static function dataMalformedAddress(): array
	{
		return [
			'host'           => ['http://[::1', 'feed', 'No feed was found at this address. Please check the address.'],
			'port'           => ['http://example.org:99999/x', 'group', 'No group was found at this address. Please check the address.'],
			'unknown target' => ['http://example.org:99999/x', '', 'The contact could not be added.'],
		];
	}

	#[DataProvider('dataMalformedAddress')]
	public function testMalformedAddressReturnsMessage(string $url, string $target, string $expected): void
	{
		self::assertSame(['success' => false, 'message' => DI::l10n()->t($expected)], $this->follow($url, $target));
	}

	public function testWrongKindOfContactIsNotFollowed(): void
	{
		$check = $this->createStub(FollowTargetCheck::class);
		$check->method('check')->willReturn('Wrong kind of contact');

		$contacts = DBA::count('contact', ['uid' => self::UID]);

		self::assertSame(['success' => false, 'message' => 'Wrong kind of contact'], $this->follow('https://example.org/group', 'feed', $check));
		self::assertSame($contacts, DBA::count('contact', ['uid' => self::UID]));
	}

	public function testInvalidTokenIsRejected(): void
	{
		$_REQUEST['form_security_token'] = 'invalid';

		$this->expectException(ForbiddenException::class);

		$this->follow('https://example.org/feed', 'feed');
	}

	public function testPendingContactGetsItsOwnMessage(): void
	{
		$module  = $this->module($this->dice->create(FollowTargetCheck::class));
		$message = new ReflectionMethod($module, 'getAddedMessage');

		self::assertSame(DI::l10n()->t('The contact has been added.'), $message->invoke($module, self::CONTACT));

		DBA::update('contact', ['pending' => true], ['id' => self::CONTACT]);

		self::assertSame(DI::l10n()->t('The request has been sent. It has to be approved by the contact.'), $message->invoke($module, self::CONTACT));
	}
}
