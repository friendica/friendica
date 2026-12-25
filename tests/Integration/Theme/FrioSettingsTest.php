<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Delivery\Content\ContactSelector;
use Friendica\Base\Hooks\Hook;
use Friendica\Base\Render\Renderer;
use Friendica\Delivery\Theme\Theme;
use Friendica\DI;
use Friendica\Delivery\Module\Admin\Themes\Embed;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;

/**
 * The settings, the page init and the installation of the theme frio.
 *
 * The behaviour stays the same as before the functions of the theme were replaced by the interfaces of its bootstrap.
 */
class FrioSettingsTest extends FixtureTestCase
{
	private const USER_ID = 1042; // Local user from api.fixture.php.

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		Theme::install('frio');
		DI::appHelper()->setCurrentTheme('frio');

		$this->assertTrue(DI::themeHelper()->hasSettings('frio'));
		$this->assertTrue(DI::themeHelper()->hasAdminSettings('frio'));
	}

	protected function tearDown(): void
	{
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
		$this->assertSame('', DI::themeHelper()->getSettingsContent('frio'));
	}

	public function testUserSettingsShowTheForm(): void
	{
		$this->logIn();

		$html = DI::themeHelper()->getSettingsContent('frio');

		foreach (['frio_scheme', 'frio_scheme_accent', 'frio_always_open_compose', 'frio_enable_advancedcomposer', 'frio_show_nav_labels', 'frio_show_action_labels'] as $field) {
			$this->assertStringContainsString('name="' . $field . '"', $html, $field);
		}
		$this->assertStringNotContainsString('frio-settings-submit-admin', $html);
	}

	public function testUserSettingsAreSaved(): void
	{
		$this->logIn();

		$request = [
			'frio-settings-submit' => '1',
			'frio_scheme'          => 'dark',
			'frio_nav_bg'          => '#112233',
			'frio_link_color'      => '#445566',
		];

		DI::themeHelper()->saveSettings('frio', $request);

		$this->assertSame('dark', DI::pConfig()->get(self::USER_ID, 'frio', 'scheme'));
		$this->assertSame('#112233', DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));
		$this->assertSame('#445566', DI::pConfig()->get(self::USER_ID, 'frio', 'link_color'));
		$this->assertNull(DI::pConfig()->get(self::USER_ID, 'frio', 'background_color'));
	}

	public function testUserSettingsAreNotSavedWithoutLogin(): void
	{
		$request = ['frio-settings-submit' => '1', 'frio_nav_bg' => '#112233'];

		DI::themeHelper()->saveSettings('frio', $request);

		$this->assertNull(DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));
	}

	public function testUserSettingsAreNotSavedWithoutTheSubmitButton(): void
	{
		$this->logIn();

		$request = ['frio_nav_bg' => '#112233'];

		DI::themeHelper()->saveSettings('frio', $request);

		$this->assertNull(DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));
	}

	public function testAdminSettingsAreEmptyWithoutLogin(): void
	{
		$this->assertSame('', DI::themeHelper()->getAdminSettingsContent('frio'));
	}

	public function testAdminSettingsShowTheFormForTheNode(): void
	{
		$this->logIn();
		DI::config()->set('frio', 'scheme', '---');
		DI::config()->set('frio', 'nav_bg', '#abcdef');

		$html = DI::themeHelper()->getAdminSettingsContent('frio');

		$this->assertStringContainsString('name="frio_nav_bg"', $html);
		$this->assertStringContainsString('#abcdef', $html);
	}

	public function testAdminSettingsAreNotSavedForOtherUsers(): void
	{
		$this->logIn();

		$request = ['frio-settings-submit' => '1', 'frio_nav_bg' => '#112233'];

		DI::themeHelper()->saveAdminSettings('frio', $request);

		$this->assertNull(DI::config()->get('frio', 'nav_bg'));
	}

	public function testAdminSettingsAreSavedForTheSiteAdmin(): void
	{
		$this->logIn();
		DI::dba()->update('user', ['email' => 'admin@example.test'], ['uid' => self::USER_ID]);
		DI::config()->set('config', 'admin_email', 'admin@example.test');

		$request = ['frio-settings-submit' => '1', 'frio_nav_bg' => '#112233'];

		DI::themeHelper()->saveAdminSettings('frio', $request);

		$this->assertSame('#112233', DI::config()->get('frio', 'nav_bg'));
	}

	public function testAChangeOfTheSchemeAdjustsTheStyleOfThePlatformIcons(): void
	{
		$this->logIn();
		DI::pConfig()->set(self::USER_ID, 'accessibility', 'platform_icon_style', ContactSelector::SVG_BLACK);

		$request = ['frio-settings-submit' => '1', 'frio_scheme' => 'dark'];
		DI::themeHelper()->saveSettings('frio', $request);

		$this->assertEquals(ContactSelector::SVG_WHITE, DI::pConfig()->get(self::USER_ID, 'accessibility', 'platform_icon_style'));
		$this->assertNotNull(DI::pConfig()->get(self::USER_ID, 'frio', 'css_modified'));

		$request = ['frio-settings-submit' => '1', 'frio_scheme' => 'light'];
		DI::themeHelper()->saveSettings('frio', $request);

		$this->assertEquals(ContactSelector::SVG_BLACK, DI::pConfig()->get(self::USER_ID, 'accessibility', 'platform_icon_style'));
	}

	public function testOnlyTheActionLabelsAreShownByDefault(): void
	{
		$this->logIn();

		$html = DI::themeHelper()->getSettingsContent('frio');

		$this->assertMatchesRegularExpression('/name="frio_show_action_labels"[^>]*checked/', $html);
		$this->assertDoesNotMatchRegularExpression('/name="frio_show_nav_labels"[^>]*checked/', $html);
	}

	public function testAChildThemeWithoutSettingsUsesTheOnesOfFrio(): void
	{
		$this->logIn();
		$directory = 'view/theme/zzfriochild';
		mkdir($directory);

		try {
			file_put_contents($directory . '/theme.php', "<?php\n");
			$this->assertFalse(DI::themeHelper()->hasSettings('zzfriochild'));

			// What the child theme does while it is in use
			DI::appHelper()->setThemeInfoValue('extends', 'frio');

			$this->assertStringContainsString('name="frio_scheme"', DI::themeHelper()->getSettingsContent('zzfriochild'));

			$request = ['frio-settings-submit' => '1', 'frio_nav_bg' => '#112233'];
			$this->assertTrue(DI::themeHelper()->saveSettings('zzfriochild', $request));
			$this->assertSame('#112233', DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));

			// The button of the settings page is named after the theme in use
			DI::appHelper()->setCurrentTheme('zzfriochild');
			$request = ['zzfriochild-settings-submit' => '1', 'frio_nav_bg' => '#445566'];
			DI::themeHelper()->saveSettings('zzfriochild', $request);
			$this->assertSame('#445566', DI::pConfig()->get(self::USER_ID, 'frio', 'nav_bg'));
			DI::appHelper()->setCurrentTheme('frio');

			// The settings for the site are not inherited
			$this->assertFalse(DI::themeHelper()->hasAdminSettings('zzfriochild'));
		} finally {
			DI::appHelper()->setThemeInfoValue('extends', '');
			unlink($directory . '/theme.php');
			rmdir($directory);
		}
	}

	public function testTheAdminPageOfFrioSwitchesToFrio(): void
	{
		DI::appHelper()->setCurrentTheme('vier');

		$this->dice->create(Embed::class, [[], ['theme' => 'frio']]);

		$this->assertSame('frio', DI::appHelper()->getCurrentTheme());
	}

	public function testChildThemesMayStillCallTheDeprecatedFunctions(): void
	{
		require_once 'view/theme/frio/theme.php';

		// called by name, static analysis would report the deprecation
		unset($GLOBALS['frio']);

		foreach (['frio_init', 'frio_install'] as $function) {
			$this->assertIsCallable($function, $function);

			call_user_func($function);
		}

		global $frio;
		$this->assertSame('view/theme/frio', $frio);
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
