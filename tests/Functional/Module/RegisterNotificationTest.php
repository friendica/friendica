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
use Friendica\Module\Register;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Object\EMail\IEmail;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\Emailer;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

/**
 * Mails to the administrators about new accounts
 */
final class RegisterNotificationTest extends FixtureTestCase
{
	private const ADMIN_UID   = 1042;
	private const ADMIN_EMAIL = 'admin@example.com';
	private const USER_EMAIL  = 'newcomer@example.org';
	private const PASSWORD    = 'Newcomer-password-for-tests-42';

	protected function setUp(): void
	{
		parent::setUp();

		$this->dice = $this->dice->addRule(Emailer::class, ['instanceOf' => RecordingEmailer::class, 'shared' => true]);
		DI::init($this->dice);

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DBA::update('user', ['email' => self::ADMIN_EMAIL, 'language' => 'en'], ['uid' => self::ADMIN_UID]);
		DI::config()->set('config', 'admin_email', self::ADMIN_EMAIL);
		DI::config()->set('system', 'admin_inactivity_limit', 0);
		DI::config()->set('system', 'disable_email_validation', true);
		DI::config()->set('system', 'disable_password_exposed', true);
		DI::config()->set('system', 'register_notification', true);
		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		$_POST    = [];
		$_REQUEST = [];

		parent::tearDown();
	}

	public static function registrations(): array
	{
		return [
			'approval needed'                => [Register::APPROVE, self::PASSWORD, 'registration request', '/moderation/users/pending'],
			'open with password'             => [Register::OPEN, self::PASSWORD, 'new registration', '/moderation/users'],
			'open with a generated password' => [Register::OPEN, '', 'new registration', '/moderation/users'],
		];
	}

	#[DataProvider('registrations')]
	public function testAdminMailLinksToTheUserListWithoutTheEmailAddress(int $policy, string $password, string $subject, string $path): void
	{
		DI::config()->set('config', 'register_policy', $policy);

		$this->register($password);

		$mail = $this->adminMail();
		self::assertStringContainsString($subject, $mail->getSubject());

		$text = $mail->getMessage(true);
		self::assertStringContainsString("Display name: New Comer\n", $text);
		self::assertStringContainsString("Username: newcomer\n", $text);
		self::assertMatchesRegularExpression('#Please visit ' . preg_quote(DI::baseUrl() . $path, '#') . ' to #', $text);

		$html = $mail->getMessage();
		self::assertStringContainsString('href="' . DI::baseUrl() . $path . '"', $html);

		self::assertStringNotContainsString(self::USER_EMAIL, $mail->getSubject() . $text . $html . $mail->getAdditionalMailHeaderString());
	}

	private function register(string $password): void
	{
		$module = DI::getDice()->create(Register::class, [$_SERVER, []]);

		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('register');
		$_POST                           = [
			'register_type' => '',
			'username'      => 'New Comer',
			'nickname'      => 'newcomer',
			'field1'        => self::USER_EMAIL,
			'repeat'        => self::USER_EMAIL,
			'password1'     => $password,
			'confirm'       => $password,
			'permonlybox'   => 'Please let me in',
			'language'      => 'en',
		];

		try {
			(new ReflectionMethod($module, 'post'))->invoke($module, []);
			self::fail('Expected a redirect, got: ' . implode(' ', DI::sysmsg()->flushNotices()));
		} catch (FoundException) {
		}
	}

	private function adminMail(): IEmail
	{
		$emailer = DI::emailer();
		self::assertInstanceOf(RecordingEmailer::class, $emailer);

		$mails = array_values(array_filter($emailer->sent, static fn (IEmail $mail): bool => $mail->getToAddress() === self::ADMIN_EMAIL));
		self::assertCount(1, $mails);

		return $mails[0];
	}
}
