<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Base\Event\AddonSettingsPostEvent;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Module\Settings\Addons;
use Friendica\Base\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;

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
		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('redirect')->willThrowException(new FoundException());

		$args = $this->createStub(Arguments::class);
		$args->method('getMethod')->willReturn('POST');
		$args->method('getQueryString')->willReturn('settings/addon');

		return new Addons(
			$this->dice->create(EventDispatcherInterface::class),
			$this->dice->create(IHandleUserSessions::class),
			$this->dice->create(Page::class),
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
