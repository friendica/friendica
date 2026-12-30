<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Core\DiceContainer;
use Friendica\Core\Hook;
use Friendica\Core\Hooks\HookRegistry;
use Friendica\Core\Theme;
use Friendica\DI;
use Friendica\Event\ItemPhotoMenuEvent;
use Friendica\Module\Admin\Themes\Embed;
use Friendica\Service\Theme\ThemeFactory;
use Friendica\Service\Theme\ThemeManager;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\Profiler;
use Psr\Log\AbstractLogger;

/**
 * How the ThemeManager drives themes that have a bootstrap.php
 */
class ThemeManagerTest extends FixtureTestCase
{
	private const THEME   = 'zzbootstraptest';
	private const BROKEN  = 'zzbrokentest';
	private const DENIED  = 'zzdeniedtest';
	private const LIST    = 'zzlisttest';
	private const MISSING = 'zzmissingmethodtest';
	private const FAILING = 'zzfailinginittest';
	private const ONCE    = 'zzoncetest';

	private const THEMES = [self::THEME, self::BROKEN, self::DENIED, self::LIST, self::MISSING, self::FAILING, self::ONCE];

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
			use Friendica\Theme\InitializesPage;
			use Friendica\Theme\InstallableTheme;
			use Friendica\Theme\ProvidesThemeAdminSettings;
			use Friendica\Theme\ProvidesThemeSettings;
			use Friendica\Theme\ThemeBootstrap;
			use Psr\Log\LoggerInterface;

			return new class () implements ThemeBootstrap, InstallableTheme, InitializesPage, ProvidesThemeSettings, ProvidesThemeAdminSettings {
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

				public function initPage(): void
				{
					$GLOBALS['zzbootstraptest']['page'] = ($GLOBALS['zzbootstraptest']['page'] ?? 0) + 1;
				}

				public function getSettingsContent(): string
				{
					return '<p>settings</p>';
				}

				public function saveSettings(array $request): void
				{
					$GLOBALS['zzbootstraptest']['saved'] = $request['value'];
				}

				public function getAdminSettingsContent(): string
				{
					return '<p>admin settings</p>';
				}

				public function saveAdminSettings(array $request): void
				{
					$GLOBALS['zzbootstraptest']['adminSaved'] = $request['value'];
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

	/**
	 * A bootstrap file with the given answers, everything else is empty
	 */
	private function bootstrap(string $events, string $init = ''): string
	{
		return <<<PHP
			<?php

			use Friendica\Theme\Event\ThemeStartEvent;
			use Friendica\Theme\ThemeBootstrap;

			return new class () implements ThemeBootstrap {
				public function getRequiredDependencies(): array
				{
					return [];
				}

				public function getSubscribedEvents(): array
				{
					return $events;
				}

				public function initTheme(ThemeStartEvent \$event): void
				{
					$init
				}

				public function onItemPhotoMenu(\$event): void
				{
					\$event->setMenuArray(['failing' => 'yes']);
				}
			};
			PHP;
	}

	/**
	 * Allows a theme without installing it, like a theme that broke after its installation
	 */
	private function allow(string ...$themes): void
	{
		Theme::setAllowedList([...Theme::getAllowedList(), ...$themes]);
	}

	protected function tearDown(): void
	{
		try {
			foreach (self::THEMES as $theme) {
				Theme::uninstall($theme);
			}
		} finally {
			Hook::loadHooks();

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

		file_put_contents($directory . '/theme.php', "<?php\n\n/**\n * Name: $theme\n * Description: For testing purpose only\n * Version: 1.0\n */\n");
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
		$this->assertFalse(Theme::install(self::BROKEN));
		$this->allow(self::BROKEN);
		Theme::install(self::THEME);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::THEME);

		$this->assertSame(['pm' => 'message/new/1', 'zz' => 'bootstrap'], $this->dispatch());
	}

	public function testAThemeMayNotAskForServicesOutsideTheAllowList(): void
	{
		$this->assertFalse(Theme::install(self::DENIED));
		$this->allow(self::DENIED);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::DENIED);

		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());
	}

	public function testAThemeThatSubscribesWithAListIsSkipped(): void
	{
		$this->createTheme(self::LIST, $this->bootstrap("['onItemPhotoMenu']"));
		$this->allow(self::LIST);
		Theme::install(self::THEME);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::LIST);

		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());
	}

	public function testAThemeWithAMissingListenerMethodIsSkippedAsAWhole(): void
	{
		$this->createTheme(self::MISSING, $this->bootstrap('[\Friendica\Event\ItemPhotoMenuEvent::NAME => \'onItemPhotoMenu\', \'other\' => \'missing\']'));
		$this->allow(self::MISSING);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::MISSING);

		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());
	}

	public function testAThemeWhoseInitThrowsIsStartedOnlyOnce(): void
	{
		$this->createTheme(self::FAILING, $this->bootstrap(
			'[\Friendica\Event\ItemPhotoMenuEvent::NAME => \'onItemPhotoMenu\']',
			"\$GLOBALS['zzbootstraptest']['failing'] = (\$GLOBALS['zzbootstraptest']['failing'] ?? 0) + 1; throw new \\RuntimeException('init failed');",
		));
		$this->allow(self::FAILING);
		$this->boot();
		DI::appHelper()->setCurrentTheme(self::FAILING);

		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());
		$this->assertSame(['pm' => 'message/new/1'], $this->dispatch());
		$this->assertTrue(DI::themeHelper()->startTheme(self::FAILING));
		$this->assertNull(DI::themeHelper()->getSettingsContent(self::FAILING));
		$this->assertSame(1, $GLOBALS['zzbootstraptest']['failing']);
	}

	public function testABrokenBootstrapFileIsLoadedOnlyOnce(): void
	{
		// The function would be declared a second time if the file was loaded again
		$this->createTheme(self::ONCE, "<?php\n\nfunction zzoncetest_helper() {}\n\nreturn 'not a theme';\n");
		$this->allow(self::ONCE);
		$this->boot();

		$this->assertNull(DI::themeHelper()->getSettingsContent(self::ONCE));
		$this->assertFalse(Theme::install(self::ONCE));
	}

	public function testAFailedStartIsNotLoggedForEveryEvent(): void
	{
		$this->createTheme(self::FAILING, $this->bootstrap(
			'[\Friendica\Event\ItemPhotoMenuEvent::NAME => \'onItemPhotoMenu\']',
			"throw new \\RuntimeException('init failed');",
		));
		$this->allow(self::FAILING);

		$logger = new class () extends AbstractLogger {
			public int $errors = 0;

			public function log($level, \Stringable|string $message, array $context = []): void
			{
				$this->errors++;
			}
		};
		$manager = new ThemeManager(
			$this->dice,
			$this->dice->create(ThemeFactory::class),
			DI::appHelper(),
			DI::config(),
			$logger,
			$this->dice->create(Profiler::class),
			$this->dice->create(HookRegistry::class),
		);
		/** @var \Friendica\Core\Event\EventDispatcher $dispatcher */
		$dispatcher = DI::eventDispatcher();
		$manager->bootThemes($dispatcher);
		DI::appHelper()->setCurrentTheme(self::FAILING);

		$this->dispatch();
		$this->dispatch();
		$this->dispatch();

		$this->assertSame(1, $logger->errors);
	}

	public function testListenersOfThemesRunAfterTheOthers(): void
	{
		Theme::install(self::THEME);
		$this->boot();
		/** @var \Friendica\Core\Event\EventDispatcher $dispatcher */
		$dispatcher = DI::eventDispatcher();
		$dispatcher->addListener(ItemPhotoMenuEvent::NAME, static function (ItemPhotoMenuEvent $event): void {
			$event->setMenuArray($event->getMenuArray() + ['addon' => 'first']);
		});
		DI::appHelper()->setCurrentTheme(self::THEME);

		$this->assertSame(['pm', 'addon', 'zz'], array_keys($this->dispatch()));
	}

	public function testThePageIsPreparedOnlyOnce(): void
	{
		Theme::install(self::THEME);

		DI::themeHelper()->startTheme(self::THEME);
		DI::themeHelper()->startTheme(self::THEME);

		$this->assertSame(1, $GLOBALS['zzbootstraptest']['page']);
	}

	public function testTheSettingsComeFromTheBootstrap(): void
	{
		Theme::install(self::THEME);
		$helper = DI::themeHelper();

		$this->assertTrue($helper->hasSettings(self::THEME));
		$this->assertTrue($helper->hasAdminSettings(self::THEME));
		$this->assertSame('<p>settings</p>', $helper->getSettingsContent(self::THEME));
		$this->assertSame('<p>admin settings</p>', $helper->getAdminSettingsContent(self::THEME));
		$this->assertTrue($helper->saveSettings(self::THEME, ['value' => 'mine']));
		$this->assertTrue($helper->saveAdminSettings(self::THEME, ['value' => 'ours']));
		$this->assertSame('mine', $GLOBALS['zzbootstraptest']['saved']);
		$this->assertSame('ours', $GLOBALS['zzbootstraptest']['adminSaved']);
	}

	public function testTheAdminPageOfABootstrapThemeSwitchesToIt(): void
	{
		DI::appHelper()->setCurrentTheme('vier');

		$this->dice->create(Embed::class, [[], ['theme' => self::THEME]]);

		$this->assertSame(self::THEME, DI::appHelper()->getCurrentTheme());
	}

	public function testAThemeWithSettingsForTheAdminsOnlyHasNoneForTheUsers(): void
	{
		$this->createTheme(self::LIST, <<<'PHP'
			<?php

			use Friendica\Theme\Event\ThemeStartEvent;
			use Friendica\Theme\ProvidesThemeAdminSettings;
			use Friendica\Theme\ThemeBootstrap;

			return new class () implements ThemeBootstrap, ProvidesThemeAdminSettings {
				public function getRequiredDependencies(): array
				{
					return [];
				}

				public function getSubscribedEvents(): array
				{
					return [];
				}

				public function initTheme(ThemeStartEvent $event): void {}

				public function getAdminSettingsContent(): string
				{
					return 'admin';
				}

				public function saveAdminSettings(array $request): void {}
			};
			PHP);

		$this->assertFalse(DI::themeHelper()->hasSettings(self::LIST));
		$this->assertNull(DI::themeHelper()->getSettingsContent(self::LIST));
		$this->assertTrue(DI::themeHelper()->hasAdminSettings(self::LIST));
	}

	public function testAThemeGetsThePageOfTheRequest(): void
	{
		$this->createTheme(self::LIST, <<<'PHP'
			<?php

			use Friendica\App\Page;
			use Friendica\Theme\Event\ThemeStartEvent;
			use Friendica\Theme\ThemeBootstrap;

			return new class () implements ThemeBootstrap {
				public function getRequiredDependencies(): array
				{
					return [Page::class];
				}

				public function getSubscribedEvents(): array
				{
					return [];
				}

				public function initTheme(ThemeStartEvent $event): void
				{
					$GLOBALS['zzbootstraptest']['page'] = $event->getContainer()->get(Page::class);
				}
			};
			PHP);

		DI::themeHelper()->startTheme(self::LIST);

		$this->assertSame(DI::page(), $GLOBALS['zzbootstraptest']['page']);
	}

	public function testHookRowsOfABootstrapThemeAreIgnoredAndRemovedOnInstall(): void
	{
		$file = 'view/theme/' . self::THEME . '/theme.php';
		file_put_contents($file, "\nfunction zzbootstraptest_hook(): void\n{\n\t\$GLOBALS['zzbootstraptest']['hook'] = true;\n}\n", FILE_APPEND);
		Hook::register('zzbootstraphook', $file, 'zzbootstraptest_hook');
		Hook::loadHooks();

		DI::appHelper()->setCurrentTheme(self::THEME);
		Hook::callAll('zzbootstraphook');

		$this->assertArrayNotHasKey('zzbootstraptest', $GLOBALS);

		Theme::install(self::THEME);

		$this->assertFalse(DI::dba()->exists('hook', ['file' => $file]));
	}
	public function testTheContainerProvidesEveryAllowedService(): void
	{
		$services = (new \ReflectionClassConstant(ThemeManager::class, 'ALLOWED_SERVICES'))->getValue();
		$core     = DiceContainer::fromBasePath(dirname(__DIR__, 3));

		foreach ($services as $service) {
			$this->assertTrue($core->has($service), $service);
		}
	}
}
