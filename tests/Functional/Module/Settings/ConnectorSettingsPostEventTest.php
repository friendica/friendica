<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\DI;
use Friendica\Base\Event\ConnectorSettingsPostEvent;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Module\Settings\Connectors;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;

final class ConnectorSettingsPostEventTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', 1042);

		$_REQUEST['form_security_token'] = BaseSettings::getFormSecurityToken('settings_connectors');
	}

	protected function tearDown(): void
	{
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	private function module(): Connectors
	{
		$baseUrl = $this->createStub(BaseURL::class);
		$baseUrl->method('redirect')->willThrowException(new FoundException());

		$args = $this->createStub(Arguments::class);
		$args->method('getMethod')->willReturn('POST');
		$args->method('getQueryString')->willReturn('settings/connectors');

		return new Connectors(
			$this->dice->create(SystemMessages::class),
			$this->dice->create(Database::class),
			$this->dice->create(IManagePersonalConfigValues::class),
			$this->dice->create(IManageConfigValues::class),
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

	public function testTheEventGetsTheRequestAfterTheSettingsAreSaved(): void
	{
		$request  = null;
		$interval = null;

		$this->listenTo(ConnectorSettingsPostEvent::NAME, function (ConnectorSettingsPostEvent $event) use (&$request, &$interval): void {
			$request = $event->getRequestArray();
			// Read in the listener: the value is only saved if the event is dispatched after the settings are saved
			$interval = (int) DI::pConfig()->get(1042, 'system', 'minimum_posting_interval');
		});

		$post = [
			'general-submit'           => '1',
			'accept_only_sharer'       => '1',
			'enable_cw'                => '1',
			'enable_smart_shortening'  => '1',
			'simple_shortening'        => '0',
			'attach_link_title'        => '0',
			'api_spoiler_title'        => '0',
			'api_auto_attach'          => '0',
			'article_mode'             => '0',
			'minimum_posting_interval' => '5',
			'connector_option'         => 'value',
		];

		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, $post);
			$this->fail('The post is expected to redirect');
		} catch (FoundException) {
		}

		$this->assertSame($post, $request);
		$this->assertSame(5, $interval);
	}

	public function testTheEventIsNotDispatchedWithAnInvalidToken(): void
	{
		$_REQUEST['form_security_token'] = 'invalid';

		$dispatched = false;

		$this->listenTo(ConnectorSettingsPostEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, ['general-submit' => '1']);
			$this->fail('The post is expected to redirect');
		} catch (FoundException) {
		}

		$this->assertFalse($dispatched);
	}
}
