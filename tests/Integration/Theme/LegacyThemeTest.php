<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Base\Hooks\Hook;
use Friendica\Base\Hooks\HookEventBridge;
use Friendica\Delivery\Theme\Theme;
use Friendica\DI;
use Friendica\Base\Event\ItemPhotoMenuEvent;
use Friendica\Test\FixtureTestCase;

/**
 * Themes that have only a theme.php, like vier and themes of third parties.
 *
 * Pins down the way that stays when themes get a bootstrap.
 */
class LegacyThemeTest extends FixtureTestCase
{
	private const THEME = 'zzlegacytest';

	private const DIRECTORY = 'view/theme/zzlegacytest/';

	protected function setUp(): void
	{
		parent::setUp();

		/** @var \Friendica\Base\Event\EventDispatcher */
		$eventDispatcher = DI::eventDispatcher();
		foreach (HookEventBridge::getStaticSubscribedEvents() as $eventName => $method) {
			$eventDispatcher->addListener($eventName, [HookEventBridge::class, $method]);
		}

		mkdir(self::DIRECTORY);
		file_put_contents(self::DIRECTORY . 'style.css', '');
		file_put_contents(self::DIRECTORY . 'theme.php', <<<'PHP'
			<?php
			/*
			 * Name: zzlegacytest
			 * Description: Theme of a third party
			 * Version: 1.2.3
			 * Author: Somebody <https://example.test/somebody>
			 * Features: compose_page
			 */
			use Friendica\Base\Hooks\Hook;
			use Friendica\DI;

			function zzlegacytest_install(): void
			{
				Hook::register('item_photo_menu', 'view/theme/zzlegacytest/theme.php', 'zzlegacytest_item_photo_menu');
				DI::config()->set('zzlegacytest', 'installed', true);
			}

			function zzlegacytest_uninstall(): void
			{
				DI::config()->set('zzlegacytest', 'installed', false);
			}

			function zzlegacytest_item_photo_menu(&$arr): void
			{
				$arr['menu']['zz'] = 'legacy';
			}
			PHP);
	}

	protected function tearDown(): void
	{
		Theme::uninstall(self::THEME);
		Hook::loadHooks();

		unlink(self::DIRECTORY . 'style.css');
		unlink(self::DIRECTORY . 'theme.php');
		rmdir(self::DIRECTORY);

		parent::tearDown();
	}

	public function testInstallCallsTheFunctionOfTheTheme(): void
	{
		$this->assertTrue(Theme::install(self::THEME));

		$this->assertTrue(DI::config()->get(self::THEME, 'installed'));
		$this->assertContains(self::THEME, Theme::getAllowedList());
		$this->assertSame(
			[['hook' => 'item_photo_menu', 'function' => 'zzlegacytest_item_photo_menu']],
			DI::dba()->selectToArray('hook', ['hook', 'function'], ['file' => self::DIRECTORY . 'theme.php']),
		);
	}

	public function testUninstallCallsTheFunctionOfTheThemeAndRemovesItsHooks(): void
	{
		Theme::install(self::THEME);

		$this->assertTrue(Theme::uninstall(self::THEME));

		$this->assertFalse(DI::config()->get(self::THEME, 'installed'));
		$this->assertNotContains(self::THEME, Theme::getAllowedList());
		$this->assertSame([], DI::dba()->selectToArray('hook', ['hook'], ['file' => self::DIRECTORY . 'theme.php']));
	}

	public function testTheHookRunsOnlyForTheCurrentTheme(): void
	{
		Theme::install(self::THEME);
		Hook::loadHooks();

		DI::appHelper()->setCurrentTheme(self::THEME);
		$current = DI::eventDispatcher()->dispatch(new ItemPhotoMenuEvent(['id' => 1], ['pm' => 'x']))->getMenuArray();

		DI::appHelper()->setCurrentTheme('frio');
		$other = DI::eventDispatcher()->dispatch(new ItemPhotoMenuEvent(['id' => 1], ['pm' => 'x']))->getMenuArray();

		$this->assertSame(['pm' => 'x', 'zz' => 'legacy'], $current);
		$this->assertSame(['pm' => 'x'], $other);
	}

	public function testInfoComesFromTheCommentOfThemeFile(): void
	{
		$info = Theme::getInfo(self::THEME);

		$this->assertSame(self::THEME, $info['name']);
		$this->assertSame('Theme of a third party', $info['description']);
		$this->assertSame('1.2.3', $info['version']);
		$this->assertSame('https://example.test/somebody', $info['author'][0]['link']);
		$this->assertSame(['compose_page'], $info['features']);
	}

	public function testVierHasNoHooks(): void
	{
		$this->assertTrue(Theme::install('vier'));

		try {
			$this->assertContains('vier', Theme::getAllowedList());
			$this->assertSame([], DI::dba()->selectToArray('hook', ['hook'], ['file' => 'view/theme/vier/theme.php']));
		} finally {
			Theme::uninstall('vier');
		}

		$this->assertNotContains('vier', Theme::getAllowedList());
	}
}
