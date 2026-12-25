<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Delivery\Theme\Theme;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

/**
 * How the ThemeManager handles themes with only a theme.php
 */
class LegacyThemeManagerTest extends FixtureTestCase
{
	private const GOOD     = 'zzlegacygood';
	private const BROKEN   = 'zzlegacybroken';
	private const COLORS   = 'zzlegacycolors';
	private const NO_THEME = 'zzlegacymissing';
	private const PARSE    = 'zzlegacyparse';

	/** @var string[] */
	private array $directories = [];

	protected function setUp(): void
	{
		parent::setUp();

		unset($GLOBALS['zzlegacy']);

		$this->createTheme(self::GOOD, <<<'PHP'

			function zzlegacygood_install()
			{
				$GLOBALS['zzlegacy']['installed'] = true;
			}

			function zzlegacygood_uninstall()
			{
				$GLOBALS['zzlegacy']['installed'] = false;
			}

			function zzlegacygood_get_theme_color(?int $uid = null)
			{
				return '#123456';
			}

			function zzlegacygood_get_background_color(?int $uid = null)
			{
				return null;
			}
			PHP);

		$this->createTheme(self::COLORS, <<<'PHP'

			function zzlegacycolors_get_theme_color(?int $uid = null)
			{
				return 123456;
			}
			PHP);

		$this->createTheme(self::BROKEN, <<<'PHP'

			function zzlegacybroken_install()
			{
				throw new \RuntimeException('install failed');
			}

			function zzlegacybroken_uninstall()
			{
				throw new \RuntimeException('uninstall failed');
			}
			PHP);
	}

	protected function tearDown(): void
	{
		try {
			foreach ([self::GOOD, self::BROKEN, self::COLORS] as $theme) {
				Theme::uninstall($theme);
			}
		} finally {
			foreach ($this->directories as $directory) {
				foreach (glob($directory . '/*') ?: [] as $file) {
					unlink($file);
				}
				rmdir($directory);
			}

			unset($GLOBALS['zzlegacy']);

			parent::tearDown();
		}
	}

	private function createTheme(string $theme, string $code): void
	{
		$directory = 'view/theme/' . $theme;
		mkdir($directory);
		$this->directories[] = $directory;

		file_put_contents($directory . '/theme.php', "<?php\n\n/**\n * Name: $theme\n * Description: For testing purpose only\n * Version: 1.0\n */\n" . $code . "\n");
	}

	public function testInstallCallsTheThemeAndAllowsIt(): void
	{
		$this->assertTrue(Theme::install(self::GOOD));

		$this->assertTrue($GLOBALS['zzlegacy']['installed']);
		$this->assertContains(self::GOOD, Theme::getAllowedList());
	}

	public function testInstallOfAThemeThatFailsIsRefused(): void
	{
		$this->assertFalse(Theme::install(self::BROKEN));

		$this->assertNotContains(self::BROKEN, Theme::getAllowedList());
	}

	public function testInstallOfAMissingThemeIsRefused(): void
	{
		$this->assertFalse(Theme::install(self::NO_THEME));
	}

	public function testUninstallCallsTheThemeAndRemovesIt(): void
	{
		Theme::install(self::GOOD);

		$this->assertTrue(Theme::uninstall(self::GOOD));

		$this->assertFalse($GLOBALS['zzlegacy']['installed']);
		$this->assertNotContains(self::GOOD, Theme::getAllowedList());
	}

	public function testUninstallRemovesAThemeThatFails(): void
	{
		Theme::setAllowedList([...Theme::getAllowedList(), self::BROKEN]);

		$this->assertTrue(Theme::uninstall(self::BROKEN));

		$this->assertNotContains(self::BROKEN, Theme::getAllowedList());
	}

	public function testAllowedListSkipsThemesWithoutDirectoryAndDuplicates(): void
	{
		Theme::setAllowedList([self::GOOD, self::NO_THEME, self::GOOD]);

		$this->assertSame([self::GOOD], array_values(Theme::getAllowedList()));
	}

	public function testThemeWithoutConfigHasNoSettings(): void
	{
		Theme::install(self::GOOD);

		$this->assertFalse(DI::themeHelper()->hasSettings(self::GOOD));
		$this->assertFalse(DI::themeHelper()->hasAdminSettings(self::GOOD));
		$this->assertFalse(DI::themeHelper()->canSaveAdminSettings(self::GOOD));
		$this->assertNull(DI::themeHelper()->getSettingsContent(self::GOOD));
		$this->assertNull(DI::themeHelper()->getAdminSettingsContent(self::GOOD));
		$this->assertFalse(DI::themeHelper()->saveSettings(self::GOOD, []));
		$this->assertFalse(DI::themeHelper()->saveAdminSettings(self::GOOD, []));
	}

	public function testMissingThemeHasNoSettingsAndNoColors(): void
	{
		$this->assertFalse(DI::themeHelper()->hasSettings(self::NO_THEME));
		$this->assertFalse(DI::themeHelper()->canSaveAdminSettings(self::NO_THEME));
		$this->assertNull(Theme::getThemeColor(self::NO_THEME));
		$this->assertNull(Theme::getBackgroundColor(self::NO_THEME));
	}

	public function testColorsComeFromTheFunctionsOfTheTheme(): void
	{
		$this->assertSame('#123456', Theme::getThemeColor(self::GOOD));
		$this->assertNull(Theme::getBackgroundColor(self::GOOD));
	}

	public function testColorsOfAThemeAreReturnedAsStrings(): void
	{
		$this->assertSame('123456', Theme::getThemeColor(self::COLORS));
		$this->assertNull(Theme::getBackgroundColor(self::COLORS));
	}

	public function testColorsAreNullForAThemeWithoutFunctions(): void
	{
		$this->assertNull(Theme::getThemeColor(self::BROKEN));
		$this->assertNull(Theme::getBackgroundColor(self::BROKEN));
	}

	public function testThemeWithAnErrorInTheThemeFileHasNoSettings(): void
	{
		$this->createTheme(self::PARSE, 'this is { not php');

		$this->assertFalse(DI::themeHelper()->hasSettings(self::PARSE));
		$this->assertFalse(DI::themeHelper()->hasAdminSettings(self::PARSE));
		$this->assertFalse(DI::themeHelper()->canSaveAdminSettings(self::PARSE));
		$this->assertNull(DI::themeHelper()->getAdminSettingsContent(self::PARSE));
		$this->assertNull(Theme::getThemeColor(self::PARSE));
	}
}
