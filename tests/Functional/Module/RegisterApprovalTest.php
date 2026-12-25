<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Register as RegisterModel;
use Friendica\Model\User;
use Friendica\Module\Register;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Object\EMail\IEmail;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\Emailer;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

/**
 * A registration that needs approval either reaches the admin or leaves no user behind
 */
final class RegisterApprovalTest extends FixtureTestCase
{
	private const ADMIN_UID   = 1042;
	private const ADMIN_EMAIL = 'admin@example.com';
	private const NICKNAME    = 'newcomer';
	private const NOTE        = 'Please let me in';

	protected function setUp(): void
	{
		parent::setUp();

		$this->dice = $this->dice->addRule(Emailer::class, ['instanceOf' => RecordingEmailer::class, 'shared' => true]);
		DI::init($this->dice);

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DBA::update('user', ['email' => self::ADMIN_EMAIL, 'language' => 'en'], ['uid' => self::ADMIN_UID]);
		DI::config()->set('config', 'admin_email', self::ADMIN_EMAIL);
		DI::config()->set('config', 'register_policy', Register::APPROVE);
		DI::config()->set('system', 'admin_inactivity_limit', 0);
		DI::config()->set('system', 'disable_email_validation', true);
		DI::config()->set('system', 'disable_password_exposed', true);
		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		$_POST    = [];
		$_REQUEST = [];

		parent::tearDown();
	}

	public function testRegistrationIsPendingAndReachesTheAdmin(): void
	{
		$this->register(['permonlybox' => ' ' . self::NOTE . "\r\n"]);

		$user = DBA::selectFirst('user', ['uid', 'blocked', 'verified'], ['nickname' => self::NICKNAME]);
		self::assertIsArray($user);
		self::assertSame([1, 0], [(int) $user['blocked'], (int) $user['verified']]);
		self::assertSame(self::NOTE, RegisterModel::getPendingForUser($user['uid'])['note']);
		self::assertCount(1, $this->adminMails());
	}

	public static function emptyNotes(): array
	{
		return [
			'missing'    => [[]],
			'empty'      => [['permonlybox' => '']],
			'whitespace' => [['permonlybox' => " \r\n\t"]],
			'array'      => [['permonlybox' => ['x']]],
		];
	}

	#[DataProvider('emptyNotes')]
	public function testRegistrationWithoutNoteCreatesNoUser(array $note): void
	{
		$this->register($note);

		self::assertFalse(DBA::exists('user', ['nickname' => self::NICKNAME]));
		self::assertStringContainsString(DI::l10n()->t('You have to leave a request note for the admin.'), implode(' ', DI::sysmsg()->flushNotices()));
		self::assertSame([], $this->adminMails());
	}

	public static function unstorableNotes(): array
	{
		return [
			'invalid UTF-8'         => ["spam \xff\xfe"],
			'longer than the field' => [str_repeat('a', 65536)],
		];
	}

	#[DataProvider('unstorableNotes')]
	public function testUserIsDeletedWhenTheNoteCannotBeStored(string $note): void
	{
		$this->register(['permonlybox' => $note]);

		self::assertFalse(DBA::exists('user', ['nickname' => self::NICKNAME]));
		self::assertStringContainsString(DI::l10n()->t('An internal error occured.'), implode(' ', DI::sysmsg()->flushNotices()));
		self::assertSame([], $this->adminMails());

		// The nickname is still available for a second try
		$this->register(['permonlybox' => self::NOTE]);

		self::assertTrue(DBA::exists('user', ['nickname' => self::NICKNAME]));
		self::assertCount(1, $this->adminMails());
	}

	public function testDenyDeletesUserAndRegistration(): void
	{
		$this->register(['permonlybox' => self::NOTE]);
		$uid = DBA::selectFirst('user', ['uid'], ['nickname' => self::NICKNAME])['uid'];

		self::assertTrue(User::deny(RegisterModel::getPendingForUser($uid)['hash']));

		self::assertFalse(DBA::exists('user', ['uid' => $uid]));
		self::assertFalse(DBA::exists('register', ['uid' => $uid]));
	}

	private function register(array $note): void
	{
		$module = DI::getDice()->create(Register::class, [$_SERVER, []]);

		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('register');
		$_POST                           = $note + [
			'register_type' => '',
			'username'      => 'New Comer',
			'nickname'      => self::NICKNAME,
			'field1'        => 'newcomer@example.org',
			'repeat'        => 'newcomer@example.org',
		];

		try {
			(new ReflectionMethod($module, 'post'))->invoke($module, []);
			self::fail('Expected a redirect, got: ' . implode(' ', DI::sysmsg()->flushNotices()));
		} catch (FoundException) {
		}
	}

	/** @return IEmail[] */
	private function adminMails(): array
	{
		$emailer = DI::emailer();
		self::assertInstanceOf(RecordingEmailer::class, $emailer);

		return array_values(array_filter($emailer->sent, static fn (IEmail $mail): bool => $mail->getToAddress() === self::ADMIN_EMAIL));
	}
}
