<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\App;
use Friendica\Content\Conversation\Factory\Channel as ChannelFactory;
use Friendica\Content\Conversation\Factory\Community as CommunityFactory;
use Friendica\Content\Conversation\Factory\Network as NetworkFactory;
use Friendica\Content\Conversation\Factory\Timeline as TimelineFactory;
use Friendica\Content\Conversation\Repository\UserDefinedChannel;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\Theme\ThemeHelper;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Event\DisplaySettingsPostEvent;
use Friendica\Module\BaseSettings;
use Friendica\Module\Response;
use Friendica\Module\Settings\Display;
use Friendica\Navigation\SystemMessages;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;
use Friendica\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;

final class DisplaySettingsPostEventTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	protected function setUp(): void
	{
		parent::setUp();

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', 1042);

		$_REQUEST['form_security_token'] = BaseSettings::getFormSecurityToken('settings_display');
	}

	protected function tearDown(): void
	{
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	private function module(): Display
	{
		$baseUrl = $this->createStub(App\BaseURL::class);
		$baseUrl->method('redirect')->willThrowException(new FoundException());

		$args = $this->createStub(App\Arguments::class);
		$args->method('getMethod')->willReturn('POST');
		$args->method('getQueryString')->willReturn('settings/display');

		return new Display(
			$this->dice->create(UserDefinedChannel::class),
			$this->dice->create(NetworkFactory::class),
			$this->dice->create(CommunityFactory::class),
			$this->dice->create(ChannelFactory::class),
			$this->dice->create(TimelineFactory::class),
			$this->dice->create(SystemMessages::class),
			$this->dice->create(IManagePersonalConfigValues::class),
			$this->dice->create(IManageConfigValues::class),
			$this->dice->create(EventDispatcherInterface::class),
			$this->dice->create(ThemeHelper::class),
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

	/**
	 * @return array<string, mixed>
	 */
	private function request(): array
	{
		return [
			'theme'                    => 'frio',
			'mobile_theme'             => '',
			'enable_smile'             => '1',
			'enable_spa'               => '0',
			'enable'                   => [],
			'bookmark'                 => [],
			'channel_languages'        => [],
			'filter_timeline_language' => '0',
			'first_day_of_week'        => '0',
			'calendar_default_view'    => 'month',
			'infinite_scroll'          => '0',
			'enable_smart_threading'   => '0',
			'enable_dislike'           => '0',
			'display_resharer'         => '0',
			'stay_local'               => '0',
			'compact_timeline'         => '0',
			'click_to_display'         => '0',
			'widgets_as_menu'          => '0',
			'hide_empty_descriptions'  => '0',
			'hide_custom_emojis'       => '0',
			'platform_icon_style'      => '0',
			'show_page_drop'           => '0',
			'display_eventlist'        => '0',
			'preview_mode'             => '0',
			'update_content'           => '0',
			'seen_delay'               => '5',
			'embed_external_media'     => '0',
			'embed_media'              => '0',
			'widget_timelineorder'     => '',
			'menu_timelineorder'       => '',
			'widget_timeline_reset'    => '0',
			'menu_timeline_reset'      => '0',
			'display_option'           => 'value of an addon',
		];
	}

	public function testTheEventGetsTheRequestAfterTheSettingsAreSaved(): void
	{
		$request   = null;
		$noSmilies = null;

		$this->listenTo(DisplaySettingsPostEvent::NAME, function (DisplaySettingsPostEvent $event) use (&$request, &$noSmilies): void {
			$request = $event->getRequestArray();
			// Read in the listener: the value is only changed if the event is dispatched after the settings are saved
			$noSmilies = (bool) DI::pConfig()->get(1042, 'system', 'no_smilies');
		});

		$post   = array_replace($this->request(), ['enable_smile' => '0']);
		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, $post);
			$this->fail('The post is expected to redirect');
		} catch (FoundException) {
		}

		$this->assertSame($post, $request);
		$this->assertTrue($noSmilies);
	}

	public function testTheEventIsNotDispatchedWithAnInvalidToken(): void
	{
		$_REQUEST['form_security_token'] = 'invalid';

		$dispatched = false;

		$this->listenTo(DisplaySettingsPostEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, $this->request());
			$this->fail('The post is expected to redirect');
		} catch (FoundException) {
		}

		$this->assertFalse($dispatched);
	}

	public function testTheEventIsNotDispatchedWithoutALocalUser(): void
	{
		DI::session()->set('authenticated', false);

		$dispatched = false;

		$this->listenTo(DisplaySettingsPostEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		$module = $this->module();

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, $this->request());
			$this->fail('The post is expected to be forbidden');
		} catch (ForbiddenException) {
		}

		$this->assertFalse($dispatched);
	}
}
