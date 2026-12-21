<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\App\Mode;
use Friendica\Core\Hook;
use Friendica\Core\Renderer;
use Friendica\Core\Theme;
use Friendica\DI;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;

/**
 * The settings, the page init and the installation of the theme frio.
 *
 * Pins down the behaviour before the functions of the theme are replaced by interfaces of its bootstrap.
 */
class FrioSettingsTest extends FixtureTestCase
{
	private const USER_ID = 1042; // Local user from api.fixture.php.

	/** @var array<string, mixed> */
	private array $post;

	protected function setUp(): void
	{
		parent::setUp();

		$this->post = $_POST;

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		Theme::install('frio');
		DI::appHelper()->setCurrentTheme('frio');

		$configFile = Theme::getConfigFile('frio');
		$this->assertSame('view/theme/frio/config.php', $configFile);
		require_once $configFile;
	}

	protected function tearDown(): void
	{
		$_POST = $this->post;

		Theme::uninstall('frio');
		Hook::loadHooks();
		parent::tearDown();
	}

	private function logIn(): void
	{
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::USER_ID);
	}

	public function testUserSettingsAreEmptyWithoutLogin(): void
	{
		$this->assertSame('', theme_content(DI::appHelper()));
	}

	public function testUserSettingsShowTheForm(): void
	{
		$this->logIn();

		$html = theme_content(DI::appHelper());

		foreach (['frio_scheme', 'frio_scheme_accent', 'frio_always_open_compose', 'frio_enable_advancedcomposer', 'frio_show_nav_labels', 'frio_show_action_labels'] as $field) {
			$this->assertStringContainsString('name="' . $field . '"', $html, $field);
		}
		$this->assertStringNotContainsString('frio-settings-submit-admin', $html);
	}

	public function testUserSettingsAreSaved(): void
	{
		$this->logIn();

		$_POST = [
			'frio-settings-submit' => '1',
			'frio_scheme'          => 'dark',
			'frio_nav_bg'          => '#112233',
			'frio_link_color'      => '#445566',
		];

		theme_post(DI::appHelper());

		$this->assertSame('dark', DI::pConfig()->get(self::USER_ID, 'frio', 'scheme'));
		$this->assertSame('#112233', DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));
		$this->assertSame('#445566', DI::pConfig()->get(self::USER_ID, 'frio', 'link_color'));
		$this->assertNull(DI::pConfig()->get(self::USER_ID, 'frio', 'background_color'));
	}

	public function testUserSettingsAreNotSavedWithoutLogin(): void
	{
		$_POST = ['frio-settings-submit' => '1', 'frio_nav_bg' => '#112233'];

		theme_post(DI::appHelper());

		$this->assertNull(DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));
	}

	public function testUserSettingsAreNotSavedWithoutTheSubmitButton(): void
	{
		$this->logIn();

		$_POST = ['frio_nav_bg' => '#112233'];

		theme_post(DI::appHelper());

		$this->assertNull(DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));
	}

	public function testAdminSettingsAreEmptyWithoutLogin(): void
	{
		$this->assertSame('', theme_admin(DI::appHelper()));
	}

	public function testAdminSettingsShowTheFormForTheNode(): void
	{
		$this->logIn();
		DI::config()->set('frio', 'scheme', '---');
		DI::config()->set('frio', 'nav_bg', '#abcdef');

		$html = theme_admin(DI::appHelper());

		$this->assertStringContainsString('name="frio_nav_bg"', $html);
		$this->assertStringContainsString('#abcdef', $html);
	}

	public function testAdminSettingsAreNotSavedForOtherUsers(): void
	{
		$this->logIn();

		$_POST = ['frio-settings-submit' => '1', 'frio_nav_bg' => '#112233'];

		theme_admin_post();

		$this->assertNull(DI::config()->get('frio', 'nav_bg'));
	}

	public function testAdminSettingsAreSavedForTheSiteAdmin(): void
	{
		$this->logIn();
		DI::dba()->update('user', ['email' => 'admin@example.test'], ['uid' => self::USER_ID]);
		DI::config()->set('config', 'admin_email', 'admin@example.test');

		$_POST = ['frio-settings-submit' => '1', 'frio_nav_bg' => '#112233'];

		theme_admin_post();

		$this->assertSame('#112233', DI::config()->get('frio', 'nav_bg'));
	}

	public function testPageInitSetsTheMobileFlag(): void
	{
		$mobile = $this->createStub(Mode::class);
		$mobile->method('isMobile')->willReturn(true);
		$desktop = $this->createStub(Mode::class);
		$desktop->method('isMobile')->willReturn(false);

		$page             = DI::page();
		$page['htmlhead'] = '';
		frio_init(DI::appHelper(), DI::pConfig(), DI::userSession(), $page, $desktop);
		$this->assertStringNotContainsString('is_mobile', $page['htmlhead']);

		frio_init(DI::appHelper(), DI::pConfig(), DI::userSession(), $page, $mobile);
		$this->assertStringContainsString('var is_mobile = 1;', $page['htmlhead']);
	}

	public function testPageInitSetsTheThemePath(): void
	{
		unset($GLOBALS['frio']);

		frio_init(DI::appHelper(), DI::pConfig(), DI::userSession(), DI::page(), $this->createStub(Mode::class));

		$this->assertSame('view/theme/frio', $GLOBALS['frio'] ?? null);
	}

	public function testFrioAndVierProvideNoColors(): void
	{
		$this->assertNull(Theme::getThemeColor('frio', self::USER_ID));
		$this->assertNull(Theme::getBackgroundColor('frio', self::USER_ID));
		$this->assertNull(Theme::getThemeColor('vier', self::USER_ID));
		$this->assertNull(Theme::getBackgroundColor('vier', self::USER_ID));
	}

	public function testInfoComesFromTheCommentOfThemeFile(): void
	{
		$info = Theme::getInfo('frio');

		$this->assertSame('frio', $info['name']);
		$this->assertNotSame('', $info['version']);
		$this->assertSame(['compose_page', 'advanced_composer'], $info['features']);
		$this->assertNotEmpty($info['author']);
		$this->assertNotEmpty($info['maintainer']);
	}
}
