<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\App;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\Database;
use Friendica\DI;
use Friendica\Event\AddonSettingsPostEvent;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Module\Settings\Addons;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;
use Friendica\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;

final class AddonSettingsPostEventTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', 1042);
	}

	protected function tearDown(): void
	{
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	private function module(): Addons
	{
		$baseUrl = $this->createStub(App\BaseURL::class);
		$baseUrl->method('redirect')->willThrowException(new FoundException());

		$args = $this->createStub(App\Arguments::class);
		$args->method('getMethod')->willReturn('POST');
		$args->method('getQueryString')->willReturn('settings/addon');

		return new Addons(
			$this->dice->create(Database::class),
			$this->dice->create(EventDispatcherInterface::class),
			$this->dice->create(IHandleUserSessions::class),
			$this->dice->create(App\Page::class),
			$this->dice->create(L10n::class),
			$baseUrl,
			$args,
			new NullLogger(),
			$this->dice->create(Profiler::class),
			new Response(),
			[],
			[],
		);
	}

	public function testTheEventGetsTheRequestAndThePostRedirects(): void
	{
		$_REQUEST['form_security_token'] = BaseSettings::getFormSecurityToken('settings_addon');

		$request = null;

		$this->listenTo(AddonSettingsPostEvent::NAME, function (AddonSettingsPostEvent $event) use (&$request): void {
			$request = $event->getRequestArray();
		});

		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, ['addon_option' => 'value']);
			$this->fail('The post is expected to redirect');
		} catch (FoundException) {
		}

		$this->assertSame(['addon_option' => 'value'], $request);
	}

	public function testTheEventIsNotDispatchedWithAnInvalidToken(): void
	{
		$_REQUEST['form_security_token'] = 'invalid';

		$dispatched = false;

		$this->listenTo(AddonSettingsPostEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, ['addon_option' => 'value']);
			$this->fail('The post is expected to redirect');
		} catch (FoundException) {
		}

		$this->assertFalse($dispatched);
	}
}
