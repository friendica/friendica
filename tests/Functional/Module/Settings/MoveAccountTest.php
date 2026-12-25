<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Model\User;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Module\Settings\MoveAccount;
use Friendica\Navigation\SystemMessages;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\RecordingHttpClient;
use Friendica\User\AccountMove\AccountMover;
use Friendica\Util\Profiler;
use Psr\Log\NullLogger;

final class MoveAccountTest extends FixtureTestCase
{
	private const UID      = 1042;
	private const PASSWORD = 'move-test-password';
	private const TARGET   = 'https://remote.example/users/new';

	protected function setUp(): void
	{
		parent::setUp();

		$this->dice = $this->dice->addRule(ICanSendHttpRequests::class, ['instanceOf' => RecordingHttpClient::class]);
		DI::init($this->dice, true);
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		$client = DI::httpClient();
		self::assertInstanceOf(RecordingHttpClient::class, $client);
		$client->objects[self::TARGET] = [
			'@context'    => 'https://www.w3.org/ns/activitystreams',
			'id'          => self::TARGET,
			'type'        => 'Person',
			'inbox'       => self::TARGET . '/inbox',
			'alsoKnownAs' => [User::getOwnerDataById(self::UID)['url']],
		];

		DI::dba()->update('user', ['password' => User::hashPassword(self::PASSWORD), 'legacy_password' => false], ['uid' => self::UID]);
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		DI::sysmsg()->flushNotices();
		$_REQUEST['form_security_token'] = BaseSettings::getFormSecurityToken('settings_move');
	}

	protected function tearDown(): void
	{
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	private function module(): MoveAccount
	{
		$baseUrl = $this->createStub(App\BaseURL::class);
		$baseUrl->method('redirect')->willThrowException(new FoundException());

		return new MoveAccount(
			$this->dice->create(AccountMover::class),
			$this->dice->create(SystemMessages::class),
			$this->dice->create(IHandleUserSessions::class),
			$this->dice->create(App\Page::class),
			$this->dice->create(L10n::class),
			$baseUrl,
			$this->dice->create(App\Arguments::class),
			new NullLogger(),
			$this->dice->create(Profiler::class),
			new Response(),
			[],
		);
	}

	/**
	 * @param array<string, string> $request
	 */
	private function content(array $request = []): string
	{
		return (new \ReflectionMethod(MoveAccount::class, 'content'))->invoke($this->module(), $request);
	}

	/**
	 * @param array<string, string> $request
	 * @return bool The request ended with a redirect
	 */
	private function post(array $request): bool
	{
		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, $request);
		} catch (FoundException) {
			return true;
		}

		return false;
	}

	public function testMoveAndCancel(): void
	{
		self::assertTrue($this->post(['address' => self::TARGET, 'password' => self::PASSWORD]));
		self::assertSame(self::TARGET, User::getMovedTo(self::UID));

		self::assertTrue($this->post(['cancel' => '1']));
		self::assertSame('', User::getMovedTo(self::UID));
	}

	public function testWrongPasswordIsRejected(): void
	{
		self::assertFalse($this->post(['address' => self::TARGET, 'password' => 'wrong']));

		self::assertSame('', User::getMovedTo(self::UID));
		self::assertCount(1, DI::sysmsg()->flushNotices());
	}

	public function testFailedMoveShowsNotice(): void
	{
		self::assertFalse($this->post(['address' => 'https://gone.example/users/new', 'password' => self::PASSWORD]));

		self::assertSame([DI::l10n()->t('The new account could not be found.')], DI::sysmsg()->flushNotices());
	}

	public function testFormKeepsAddressAndShowsAlias(): void
	{
		$html = $this->content(['address' => '"><script>']);

		self::assertStringContainsString('name="password"', $html);
		self::assertStringContainsString(User::getOwnerDataById(self::UID)['addr'], $html);
		self::assertStringContainsString('&quot;&gt;&lt;script&gt;', $html);
		self::assertStringNotContainsString('"><script>', $html);
	}

	public function testMovedAccountShowsOnlyTheRedirect(): void
	{
		$this->post(['address' => self::TARGET, 'password' => self::PASSWORD]);

		$html = $this->content();

		self::assertStringContainsString('href="' . self::TARGET . '"', $html);
		self::assertStringContainsString('name="cancel"', $html);
		self::assertStringNotContainsString('name="password"', $html);
	}

	public function testVisitorIsRejected(): void
	{
		DI::session()->clear();

		$this->expectException(ForbiddenException::class);

		$this->post(['address' => self::TARGET, 'password' => self::PASSWORD]);
	}
}
