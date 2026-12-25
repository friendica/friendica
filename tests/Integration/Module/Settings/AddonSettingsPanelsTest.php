<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Settings;

use Friendica\Delivery\Http\Router;
use Friendica\Base\Hooks\Hook;
use Friendica\Base\Hooks\HookEventBridge;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Base\Event\AddonSettingsEvent;
use Friendica\Base\Event\ConnectorSettingsEvent;
use Friendica\Delivery\Module\Settings\Addons;
use Friendica\Delivery\Module\Settings\Connectors;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;
use GuzzleHttp\Psr7\ServerRequest;

/**
 * The settings pages of the addons show what the legacy hooks deliver.
 */
class AddonSettingsPanelsTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	private const USER_ID = 1042; // Local user from api.fixture.php.

	private const HOOK_FILE = __DIR__ . '/../../../Util/hooks/settings_panels.php';

	protected function setUp(): void
	{
		parent::setUp();
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::USER_ID);
		$this->useHttpMethod(Router::GET);

		/** @var \Friendica\Base\Event\EventDispatcher */
		$eventDispatcher = DI::eventDispatcher();
		foreach (HookEventBridge::getStaticSubscribedEvents() as $eventName => $method) {
			$eventDispatcher->addListener($eventName, [HookEventBridge::class, $method]);
		}
	}

	protected function tearDown(): void
	{
		DI::dba()->delete('hook', ['file' => self::HOOK_FILE]);
		Hook::loadHooks();
		parent::tearDown();
	}

	private function registerHooks(string $hook, string ...$functions): void
	{
		foreach ($functions as $function) {
			DI::dba()->insert('hook', ['hook' => $hook, 'file' => self::HOOK_FILE, 'function' => $function]);
		}

		Hook::loadHooks();
	}

	private function render(string $module, string $path): string
	{
		return (string) DI::getDice()->create($module, [[], []])
			->handleRequest(new ServerRequest(Router::GET, DI::baseUrl() . '/' . $path))
			->getBody();
	}

	public function testAddonSettingsShowsPanelsButtonsAndLinks(): void
	{
		$this->registerHooks('addon_settings', 'settingstest_addon_panel', 'settingstest_addon_buttons', 'settingstest_addon_link', 'settingstest_addon_silent');

		$html = $this->render(Addons::class, 'settings/addons');

		self::assertStringContainsString('action="settings/addons/paneladdon"', $html);
		self::assertStringContainsString('<p>panel body</p>', $html);
		self::assertStringContainsString('name="paneladdon-submit"', $html);
		self::assertStringContainsString('name="first-submit"', $html);
		self::assertStringContainsString('name="second-submit"', $html);
		self::assertStringNotContainsString('name="hidden-submit"', $html, 'A button without a label is hidden');
		self::assertStringContainsString('href="settings/linkaddon"', $html);
		self::assertSame(3, substr_count($html, '<form action="settings/addons/'), 'A hook without data adds nothing');
	}

	public function testAddonSettingsButtonWithOwnLabel(): void
	{
		$this->registerHooks('addon_settings', 'settingstest_addon_label');

		$html = $this->render(Addons::class, 'settings/addons');

		self::assertStringContainsString('name="labeladdon-submit" class="btn btn-primary settings-submit" value="Own label"', $html);
	}

	public function testAddonSettingsWithoutHooksShowsNoForm(): void
	{
		self::assertStringNotContainsString('<form action="settings/addons/', $this->render(Addons::class, 'settings/addons'));
	}

	public function testConnectorSettingsShowsPanel(): void
	{
		$this->registerHooks('connector_settings', 'settingstest_connector');

		$html = $this->render(Connectors::class, 'settings/connectors');

		self::assertStringContainsString('<p>connector body</p>', $html);
		self::assertStringContainsString('class="connector-disabled" src="images/testconnector.png"', $html);
		self::assertStringContainsString('name="testconnector-submit"', $html);
	}

	public function testConnectorHookWithoutDataAddsNoSection(): void
	{
		$this->registerHooks('connector_settings', 'settingstest_connector_silent');
		$silent = $this->render(Connectors::class, 'settings/connectors');

		$this->registerHooks('connector_settings', 'settingstest_connector');
		$both = $this->render(Connectors::class, 'settings/connectors');

		self::assertStringNotContainsString('<form action="settings/connectors/', $silent);
		self::assertSame(1, substr_count($both, '<form action="settings/connectors/'));
	}

	public function testListenersAddTheirSections(): void
	{
		$this->listenTo(AddonSettingsEvent::NAME, static function (AddonSettingsEvent $event): void {
			$event->addPanel('listeneraddon', 'Listener title', '<p>listener body</p>', '');
		});
		$this->listenTo(ConnectorSettingsEvent::NAME, static function (ConnectorSettingsEvent $event): void {
			$event->addPanel('listenerconnector', 'Listener connector', '<p>listener connector body</p>');
		});

		$html = $this->render(Addons::class, 'settings/addons');

		self::assertStringContainsString('<p>listener body</p>', $html);
		self::assertStringNotContainsString('name="listeneraddon-submit"', $html);

		$html = $this->render(Connectors::class, 'settings/connectors');

		self::assertStringContainsString('<p>listener connector body</p>', $html);
		self::assertStringContainsString('name="listenerconnector-submit"', $html);
	}
}
