<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Dice\Dice;
use Friendica\App\Arguments;
use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\User;
use Friendica\Module\Register;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

/**
 * Additional accounts of a logged in user don't depend on the registration policy
 */
final class RegisterAdditionalAccountTest extends FixtureTestCase
{
	private const UID        = 1042;
	private const PARENT_UID = 1043;
	private const PASSWORD   = 'Parent-password-for-tests-42';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::config()->set('system', 'admin_inactivity_limit', 0);
		DI::config()->set('system', 'disable_email_validation', true);
		DBA::update('user', ['email' => 'parent@example.com', 'password' => password_hash(self::PASSWORD, PASSWORD_DEFAULT)], ['uid' => self::UID]);
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	protected function tearDown(): void
	{
		$_POST    = [];
		$_REQUEST = [];
		unset($_GET['pagename']);

		parent::tearDown();
	}

	public function testFormForAdditionalAccountHasNoAdminNote(): void
	{
		DI::config()->set('config', 'register_policy', Register::APPROVE);

		$html = $this->content();

		self::assertStringContainsString('parent_password', $html);
		self::assertStringNotContainsString('permonlybox', $html);
	}

	public function testFormForNewUserAsksForAdminNote(): void
	{
		DI::config()->set('config', 'register_policy', Register::APPROVE);
		DI::session()->clear();

		self::assertStringContainsString('permonlybox', $this->content());
	}

	public static function policies(): array
	{
		return [
			'approve' => [Register::APPROVE],
			'closed'  => [Register::CLOSED],
		];
	}

	#[DataProvider('policies')]
	public function testAdditionalAccountIsActiveRegardlessOfPolicy(int $policy): void
	{
		DI::config()->set('config', 'register_policy', $policy);

		try {
			$this->post();
			self::fail('Expected the redirect to the delegation page, got: ' . implode(' ', DI::sysmsg()->flushNotices()));
		} catch (FoundException) {
		}

		$user = DBA::selectFirst('user', ['uid', 'blocked', 'verified', 'parent-uid'], ['nickname' => 'sidegroup']);
		self::assertSame(['blocked' => 0, 'verified' => 1, 'parent-uid' => self::UID], [
			'blocked'    => (int) $user['blocked'],
			'verified'   => (int) $user['verified'],
			'parent-uid' => (int) $user['parent-uid'],
		]);
		self::assertFalse(DBA::exists('register', ['uid' => $user['uid']]));
	}

	public function testBlockedExtendedRegisterStopsAdditionalAccount(): void
	{
		DI::config()->set('config', 'register_policy', Register::CLOSED);
		DI::config()->set('system', 'block_extended_register', true);

		$this->post();

		self::assertSame(['Permission denied.'], DI::sysmsg()->flushNotices());
		self::assertFalse(DBA::exists('user', ['nickname' => 'sidegroup']));
	}

	public function testChildAccountCannotAddAccount(): void
	{
		DI::config()->set('config', 'register_policy', Register::CLOSED);
		DBA::insert('user', ['uid' => self::PARENT_UID, 'nickname' => 'parentaccount']);
		DBA::update('user', ['parent-uid' => self::PARENT_UID], ['uid' => self::UID]);

		$this->post();

		self::assertSame(['Only parent users can create additional accounts.'], DI::sysmsg()->flushNotices());
		self::assertFalse(DBA::exists('user', ['nickname' => 'sidegroup']));
	}

	public function testUserLimitStopsAdditionalAccount(): void
	{
		$this->closeByUserLimit();

		$this->post();

		self::assertSame(['Permission denied.'], DI::sysmsg()->flushNotices());
		self::assertFalse(DBA::exists('user', ['nickname' => 'sidegroup']));
	}

	public function testFormIsClosedWhenUserLimitIsReached(): void
	{
		$this->closeByUserLimit();

		$html = $this->content();

		self::assertStringContainsString('Registration is currently closed on this node.', $html);
		self::assertStringNotContainsString('parent_password', $html);
	}

	public function testAdminMayExceedUserLimit(): void
	{
		$this->closeByUserLimit();
		DI::config()->set('config', 'admin_email', 'parent@example.com');

		try {
			$this->post();
			self::fail('Expected the redirect to the delegation page, got: ' . implode(' ', DI::sysmsg()->flushNotices()));
		} catch (FoundException) {
		}

		self::assertTrue(DBA::exists('user', ['nickname' => 'sidegroup', 'parent-uid' => self::UID]));
	}

	public function testDailyLimitStopsAdditionalAccount(): void
	{
		DI::config()->set('config', 'register_policy', Register::OPEN);
		DI::config()->set('system', 'max_daily_registrations', 1);
		DBA::update('user', ['register_date' => DateTimeFormat::utcNow()], ['uid' => self::UID]);

		$this->post();

		self::assertFalse(DBA::exists('user', ['nickname' => 'sidegroup']));
	}

	/**
	 * Lets the user limit close the registration, like the admin settings and the cron job do
	 */
	private function closeByUserLimit(): void
	{
		DI::config()->set('config', 'register_policy', Register::OPEN);
		DI::config()->set('config', 'max_registered_users', 1);
		User::setRegisterMethodByUserCount();

		self::assertSame(Register::CLOSED, Register::getPolicy());
	}

	private function post(): void
	{
		$module = $this->module();

		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('register');
		$_POST                           = ['register_type' => 'group', 'nickname' => 'sidegroup', 'username' => 'Side group', 'parent_password' => self::PASSWORD];

		(new ReflectionMethod($module, 'post'))->invoke($module, []);
	}

	private function module(): Register
	{
		$_GET['pagename'] = 'register';
		$server           = ['REQUEST_METHOD' => Router::GET, 'QUERY_STRING' => 'pagename=register'] + $_SERVER;

		$this->dice = $this->dice->addRule(Arguments::class, [
			'instanceOf' => Arguments::class,
			'call'       => [['determine', [$server, $_GET], Dice::CHAIN_CALL]],
		]);
		DI::init($this->dice);

		return DI::getDice()->create(Register::class, [$_SERVER, []]);
	}

	private function content(): string
	{
		$module = $this->module();

		return (new ReflectionMethod($module, 'content'))->invoke($module, []);
	}
}
