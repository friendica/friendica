<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Core\Theme;
use Friendica\DI;
use Friendica\Event\ItemPhotoMenuEvent;
use Friendica\Test\FixtureTestCase;

/**
 * How the ThemeManager drives themes that have a bootstrap.php
 */
class ThemeManagerTest extends FixtureTestCase
{
	private const THEME  = 'zzbootstraptest';
	private const BROKEN = 'zzbrokentest';
	private const DENIED = 'zzdeniedtest';

	/** @var string[] */
	private array $directories = [];

	protected function setUp(): void
	{
		parent::setUp();

		unset($GLOBALS['zzbootstraptest']);

		$this->createTheme(self::THEME, <<<'PHP'
			<?php

			use Friendica\Event\ItemPhotoMenuEvent;
			use Friendica\Theme\Event\ThemeStartEvent;
			use Friendica\Theme\InstallableTheme;
			use Friendica\Theme\ThemeBootstrap;
			use Psr\Log\LoggerInterface;

			return new class () implements ThemeBootstrap, InstallableTheme {
				public function getRequiredDependencies(): array
				{
					return [LoggerInterface::class];
				}

				public function getSubscribedEvents(): array
				{
					return [ItemPhotoMenuEvent::NAME => 'onItemPhotoMenu'];
				}

				public function initTheme(ThemeStartEvent $event): void
				{
					$GLOBALS['zzbootstraptest']['init'] = ($GLOBALS['zzbootstraptest']['init'] ?? 0) + 1;
					$GLOBALS['zzbootstraptest']['logger'] = $event->getContainer()->get(LoggerInterface::class);
				}

				public function onItemPhotoMenu(ItemPhotoMenuEvent $event): void
				{
					$event->setMenuArray($event->getMenuArray() + ['zz' => 'bootstrap']);
				}

				public function install(): void
				{
					$GLOBALS['zzbootstraptest']['installed'] = true;
				}

				public function uninstall(): void
				{
					$GLOBALS['zzbootstraptest']['installed'] = false;
				}
			};
			PHP);

		$this->createTheme(self::BROKEN, "<?php\n\nreturn 'not a theme';\n");

		$this->createTheme(self::DENIED, <<<'PHP'
			<?php

			use Friendica\Database\Database;
			use Friendica\Event\ItemPhotoMenuEvent;
			use Friendica\Theme\Event\ThemeStartEvent;
			use Friendica\Theme\ThemeBootstrap;

			return new class () implements ThemeBootstrap {
				public function getRequiredDependencies(): array
				{
					return [Database::class];
				}

				public function getSubscribedEvents(): array
				{
					return [ItemPhotoMenuEvent::NAME => 'onItemPhotoMenu'];
				}

				public function initTheme(ThemeStartEvent $event): void {}

				public function onItemPhotoMenu(ItemPhotoMenuEvent $event): void
				{
					$event->setMenuArray(['denied' => 'yes']);
				}
			};
			PHP);
	}

	protected function tearDown(): void
	{
		try {
			foreach ([self::THEME, self::BROKEN, self::DENIED] as $theme) {
				Theme::uninstall($theme);
			}
		} finally {
			foreach ($this->directories as $directory) {
				foreach (glob($directory . '/*') ?: [] as $file) {
					unlink($file);
				}
				rmdir($directory);
			}

			unset($GLOBALS['zzbootstraptest']);

			parent::tearDown();
		}
	}

	private function createTheme(string $theme, string $bootstrap): void
	{
		$directory = 'view/theme/' . $theme;
		mkdir($directory);
		$this->directories[] = $directory;

		file_put_contents($directory . '/theme.php', "<?php\n\n/**\n * Name: $theme\n * Description: For testing purpose only\n * Version: 1.0\n * Extends: frio\n * Template-Engine: smarty3\n * Item-Image-Size: 400\n */\n");
		file_put_contents($directory . '/bootstrap.php', $bootstrap);
	}

	private function boot(): void
	{
		/** @var \Friendica\Core\Event\EventDispatcher $dispatcher */
		$dispatcher = DI::eventDispatcher();
		DI::themeHelper()->bootThemes($dispatcher);
	}

	private function dispatch(): array
	{
		return DI::eventDispatcher()->dispatch(new ItemPhotoMenuEvent(['id' => 1], ['pm' => 'message/new/1']))->getMenuArray();
	}

	public function testTheListenerOfAThemeRunsOnlyWhileTheThemeIsInUse(): void
	{
		$this->assertTrue(Theme::install(self::THEME));
		$this->boot();

		DI::appHelper()->setCurrentTheme('vier');
		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());

		DI::appHelper()->setCurrentTheme(self::THEME);
		$this->assertSame(['pm' => 'message/new/1', 'zz' => 'bootstrap'], $this->dispatch());
	}

	public function testThemesThatAreNotAllowedAreNotStarted(): void
	{
		$this->boot();

		DI::appHelper()->setCurrentTheme(self::THEME);

		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());
		$this->assertArrayNotHasKey('zzbootstraptest', $GLOBALS);
	}

	public function testTheThemeIsInitializedOnceWithTheServicesItAskedFor(): void
	{
		Theme::install(self::THEME);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::THEME);

		$this->dispatch();
		$this->dispatch();
		DI::themeHelper()->startTheme(self::THEME);

		$this->assertSame(1, $GLOBALS['zzbootstraptest']['init']);
		$this->assertInstanceOf(\Psr\Log\LoggerInterface::class, $GLOBALS['zzbootstraptest']['logger']);
	}

	public function testStartThemeTellsOldThemesToStartTheOldWay(): void
	{
		$this->assertTrue(DI::themeHelper()->isBootstrapTheme(self::THEME));
		$this->assertFalse(DI::themeHelper()->isBootstrapTheme('vier'));

		$this->assertTrue(DI::themeHelper()->startTheme(self::THEME));
		$this->assertFalse(DI::themeHelper()->startTheme('vier'));
		$this->assertFalse(DI::themeHelper()->startTheme('zzdoesnotexist'));
	}

	public function testInstallAndUninstallCallTheTheme(): void
	{
		$this->assertTrue(Theme::install(self::THEME));

		$this->assertTrue($GLOBALS['zzbootstraptest']['installed']);
		$this->assertContains(self::THEME, Theme::getAllowedList());

		$this->assertTrue(Theme::uninstall(self::THEME));

		$this->assertFalse($GLOBALS['zzbootstraptest']['installed']);
		$this->assertNotContains(self::THEME, Theme::getAllowedList());
	}

	public function testABrokenThemeDoesNotStopTheOthers(): void
	{
		Theme::install(self::BROKEN);
		Theme::install(self::THEME);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::THEME);

		$this->assertSame(['pm' => 'message/new/1', 'zz' => 'bootstrap'], $this->dispatch());
	}

	public function testAThemeMayNotAskForServicesOutsideTheAllowList(): void
	{
		Theme::install(self::DENIED);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::DENIED);

		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());
	}

	public function testTheInfoOfAThemeKnowsTheNewKeys(): void
	{
		$info = Theme::getInfo(self::THEME);

		$this->assertSame(self::THEME, $info['name']);
		$this->assertSame('frio', $info['extends']);
		$this->assertSame('smarty3', $info['template_engine']);
		$this->assertSame(400, $info['item_image_size']);
	}

	public function testThemesWithoutTheNewKeysKeepTheOldInfo(): void
	{
		$this->assertArrayNotHasKey('extends', Theme::getInfo('vier'));
		$this->assertArrayNotHasKey('template_engine', Theme::getInfo('vier'));
		$this->assertArrayNotHasKey('item_image_size', Theme::getInfo('vier'));
	}
}
