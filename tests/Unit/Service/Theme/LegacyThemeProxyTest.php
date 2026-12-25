<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Service\Theme;

use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Theme\LegacyThemeProxy;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * All config.php files declare the same global functions, so each test runs in a process of its own
 */
class LegacyThemeProxyTest extends TestCase
{
	private function createProxy(string $config): LegacyThemeProxy
	{
		$root = vfsStream::setup('themes', 0777, [
			'mytheme' => [
				'theme.php'  => '<?php',
				'config.php' => "<?php\n" . $config,
			],
		]);

		return new LegacyThemeProxy('mytheme', $root->url() . '/mytheme/theme.php', $this->createStub(AppHelper::class));
	}

	#[PreserveGlobalState(false)]
	#[RunInSeparateProcess]
	public function testSettingsAreHandledByTheFunctionsOfTheConfigFile(): void
	{
		$GLOBALS['zzlegacy'] = [];

		$theme = $this->createProxy(<<<'PHP'
			function theme_content($a)
			{
				return '<p>settings</p>';
			}

			function theme_post($a)
			{
				$GLOBALS['zzlegacy']['saved'] = true;
			}

			function theme_admin($a)
			{
				return '<p>admin settings</p>';
			}

			function theme_admin_post()
			{
				$GLOBALS['zzlegacy']['adminSaved'] = true;
			}
			PHP);

		$this->assertTrue($theme->hasSettings());
		$this->assertTrue($theme->hasAdminSettings());
		$this->assertTrue($theme->canSaveAdminSettings());
		$this->assertSame('<p>settings</p>', $theme->getSettingsContent());
		$this->assertSame('<p>admin settings</p>', $theme->getAdminSettingsContent());

		$theme->saveSettings([]);
		$theme->saveAdminSettings([]);

		$this->assertTrue($GLOBALS['zzlegacy']['saved']);
		$this->assertTrue($GLOBALS['zzlegacy']['adminSaved']);
	}

	#[PreserveGlobalState(false)]
	#[RunInSeparateProcess]
	public function testSettingsFunctionsWithoutReturnValueGiveEmptyContent(): void
	{
		$theme = $this->createProxy(<<<'PHP'
			function theme_content($a)
			{
				return;
			}

			function theme_admin($a)
			{
			}
			PHP);

		$this->assertSame('', $theme->getSettingsContent());
		$this->assertSame('', $theme->getAdminSettingsContent());
	}
}
