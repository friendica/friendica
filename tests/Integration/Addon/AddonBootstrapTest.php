<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Addon;

use Friendica\App\Arguments;
use Friendica\App\Mode;
use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Console\Addon;
use Friendica\Core\Container;
use Friendica\Core\DiceContainer;
use Friendica\Core\Hook;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Event\PageEndEvent;
use Friendica\Module\Admin\Addons\Details;
use Friendica\Module\Admin\Addons\Index;
use Friendica\Module\HTTPException\PageNotFound;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Service\Addon\AddonFactory;
use Friendica\Service\Addon\AddonManager;
use Friendica\Test\FixtureTestCase;

/**
 * The lifecycle of an addon that only has a bootstrap.php
 */
class AddonBootstrapTest extends FixtureTestCase
{
	/** @var string[] */
	private array $addons = [];

	protected function setUp(): void
	{
		parent::setUp();

		unset($GLOBALS['zzbootstrap']);
		DI::config()->set('config', 'sitename', 'My node');
	}

	protected function tearDown(): void
	{
		try {
			foreach ($this->addons as $addon) {
				$this->manager()->uninstallAddon($addon);
			}
		} finally {
			foreach ($this->addons as $addon) {
				foreach (glob('addon/' . $addon . '/*') ?: [] as $file) {
					unlink($file);
				}

				rmdir('addon/' . $addon);
			}

			unset($GLOBALS['zzbootstrap']);

			parent::tearDown();
		}
	}

	/**
	 * Creates an addon with a name of its own, the factory keeps one object per addon
	 *
	 * @param string $dependencies code of the returned list of services
	 * @param string $start        code that runs in initAddon()
	 * @param string $install      code that runs in install()
	 * @param string $listener     method subscribed to PageEndEvent
	 */
	private function createAddon(string $name, string $dependencies = '[Config::class]', string $start = '', string $install = '', string $listener = 'onPageEnd'): string
	{
		// The key of the config table is short
		$addon = 'zzboot' . substr(md5($name), 0, 8);

		mkdir('addon/' . $addon, 0777, true);
		$this->addons[] = $addon;

		$code = <<<'PHP'
			<?php

			/**
			 * Name: %addon%
			 * Description: For testing purpose only
			 * Version: 1.0
			 */

			use Friendica\Contracts\Addon\AddonBootstrap;
			use Friendica\Contracts\Addon\InstallableAddon;
			use Friendica\Contracts\Event\AddonStartEvent;
			use Friendica\Contracts\Event\PageEndEvent;
			use Friendica\Contracts\Service\Config;

			return new class () implements AddonBootstrap, InstallableAddon {
				private Config $config;

				public function getRequiredDependencies(): array
				{
					return %dependencies%;
				}

				public function getSubscribedEvents(): array
				{
					return [PageEndEvent::NAME => '%listener%'];
				}

				public function initAddon(AddonStartEvent $event): void
				{
					$GLOBALS['zzbootstrap']['starts'] = ($GLOBALS['zzbootstrap']['starts'] ?? 0) + 1;
					%start%
					$this->config = $event->getContainer()->get(Config::class);
				}

				public function onPageEnd(PageEndEvent $event): void
				{
					$event->setHtml($event->getHtml() . $this->config->get('config', 'sitename'));
				}

				public function install(): void
				{
					$GLOBALS['zzbootstrap']['calls'][] = 'install';
					%install%
					$GLOBALS['zzbootstrap']['installed'] = true;
				}

				public function uninstall(): void
				{
					$GLOBALS['zzbootstrap']['calls'][] = 'uninstall';
					$GLOBALS['zzbootstrap']['installed'] = false;
				}
			};
			PHP;

		file_put_contents('addon/' . $addon . '/bootstrap.php', strtr($code, ['%addon%' => $addon, '%dependencies%' => $dependencies, '%start%' => $start, '%install%' => $install, '%listener%' => $listener]));

		return $addon;
	}

	private function manager(): AddonManager
	{
		$manager = DI::addonHelper();
		assert($manager instanceof AddonManager);

		return $manager;
	}

	private function boot(): void
	{
		/** @var \Friendica\Core\Event\EventDispatcher $dispatcher */
		$dispatcher = DI::eventDispatcher();
		$container  = $this->createStub(Container::class);
		$container->method('has')->willReturn(true);
		$container->method('create')->willReturnCallback(fn (string $name): object => $this->dice->create($name));

		$this->manager()->bootAddons($container, $dispatcher);
	}

	private function loginAsAdmin(): void
	{
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', 1042);
		DI::dba()->update('user', ['email' => 'admin@example.test'], ['uid' => 1042]);
		DI::config()->set('config', 'admin_email', 'admin@example.test');
	}

	private function pageEnd(): string
	{
		return DI::eventDispatcher()->dispatch(new PageEndEvent('<body>'))->getHtml();
	}

	/** Enables the addon the way a later request finds it */
	private function enable(string $addon): void
	{
		DI::config()->set('addons', $addon, ['last_update' => 0, 'admin' => false]);
		$this->manager()->loadAddons();
	}

	public function testAnInstalledAddonListensToEvents(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		$this->boot();

		$this->assertTrue($this->manager()->installAddon($addon));

		$this->assertTrue($GLOBALS['zzbootstrap']['installed']);
		$this->assertContains($addon, $this->manager()->getAvailableAddons());
		$this->assertSame($addon, $this->manager()->getAddonInfo($addon)->getName());

		$this->boot();

		$this->assertSame('<body>My node', $this->pageEnd());
		$this->assertSame(1, $GLOBALS['zzbootstrap']['starts']);
	}

	public function testAnEnabledAddonIsStartedWithItsFirstEvent(): void
	{
		$this->enable($this->createAddon(__FUNCTION__));

		$this->boot();

		$this->assertArrayNotHasKey('zzbootstrap', $GLOBALS);
		$this->pageEnd();
		$this->assertSame('<body>My node', $this->pageEnd());
		$this->assertSame(1, $GLOBALS['zzbootstrap']['starts']);
	}

	public function testAnAddonThatCannotStartIsSkippedAndNotStartedAgain(): void
	{
		$this->enable($this->createAddon(__FUNCTION__, start: "throw new \\RuntimeException('broken');"));
		$this->boot();

		$this->assertSame('<body>', $this->pageEnd());
		$this->assertSame('<body>', $this->pageEnd());
		$this->assertSame(1, $GLOBALS['zzbootstrap']['starts']);
	}

	public function testAnEventDispatchedDuringTheStartIsNotHandledByTheStartingAddon(): void
	{
		$this->enable($this->createAddon(__FUNCTION__, start: <<<'PHP'
			if ($GLOBALS['zzbootstrap']['starts'] === 1) {
				$GLOBALS['zzbootstrap']['nested'] = \Friendica\DI::eventDispatcher()->dispatch(new \Friendica\Event\PageEndEvent('<nested>'))->getHtml();
			}
			PHP));
		$this->boot();

		$this->assertSame('<body>My node', $this->pageEnd());
		$this->assertSame('<nested>', $GLOBALS['zzbootstrap']['nested']);
		$this->assertSame(1, $GLOBALS['zzbootstrap']['starts']);
	}

	public function testABootstrapFileCannotChangeTheVariablesOfTheFactory(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		$file  = 'addon/' . $addon . '/bootstrap.php';
		file_put_contents($file, str_replace('return new class', "\$addonId = 'other';\n\nreturn new class", (string) file_get_contents($file)));
		$factory = $this->dice->create(AddonFactory::class);

		$this->assertSame($factory->create($addon), $factory->create($addon));
	}

	public function testABootstrapFileThatReturnsSomethingElseIsNotEnabled(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		file_put_contents('addon/' . $addon . '/bootstrap.php', "<?php\n\nreturn new \\stdClass();\n");
		$this->boot();

		$this->assertFalse($this->manager()->installAddon($addon));

		$this->assertFalse($this->manager()->isAddonEnabled($addon));
	}

	public function testAChangedAddonIsUninstalledAndInstalledAgain(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		$this->boot();
		$this->manager()->installAddon($addon);
		touch('addon/' . $addon . '/bootstrap.php', time() - 100);
		// The manager reads the file by its absolute path, which may still be cached
		clearstatcache();

		$this->manager()->reloadAddons();

		$this->assertSame(['install', 'uninstall', 'install'], $GLOBALS['zzbootstrap']['calls']);
		$this->assertSame(1, $GLOBALS['zzbootstrap']['starts']);
		$this->assertTrue($this->manager()->isAddonEnabled($addon));
	}

	public function testTheAdminPageNamesAnAddonThatTheReloadHasDisabled(): void
	{
		$addon = $this->createAddon(__FUNCTION__, install: "throw new \\RuntimeException('broken');");
		$this->enable($addon);
		$this->boot();
		$this->loginAsAdmin();
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		$module         = $this->dice->create(Index::class, [[]]);
		$_GET['action'] = 'reload';
		$_GET['t']      = $_REQUEST['t'] = BaseModule::getFormSecurityToken('admin_addons');

		try {
			(new \ReflectionMethod($module, 'content'))->invoke($module, []);
		} catch (FoundException) {
			// the page redirects after the reload
		} finally {
			unset($_GET['action'], $_GET['t'], $_REQUEST['t']);
		}

		$this->assertStringContainsString($addon, implode(' ', DI::sysmsg()->flushNotices()));
	}

	public function testALeftOverFileOfAnOlderVersionHasNoRoute(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		file_put_contents('addon/' . $addon . '/' . $addon . '.php', "<?php\n\nfunction {$addon}_module(): void {}\n");
		$this->enable($addon);
		$router = new Router(
			['REQUEST_METHOD' => 'GET'],
			'',
			DI::l10n(),
			DI::cache(),
			DI::lock(),
			DI::config(),
			new Arguments($addon, $addon, $addon, [$addon], 1, 'GET'),
			DI::eventDispatcher(),
			$this->manager(),
			DI::userSession(),
		);

		$this->assertSame(PageNotFound::class, $router->getModuleClass());
	}

	public function testAnAddonThatAsksForAnUnknownServiceDoesNotListen(): void
	{
		$addon = $this->createAddon(__FUNCTION__, '[Config::class, \\Friendica\\Database\\Database::class]');
		$this->boot();

		$this->assertFalse($this->manager()->installAddon($addon));

		$this->enable($addon);
		$this->boot();

		$this->assertSame('<body>', $this->pageEnd());
		$this->assertArrayNotHasKey('zzbootstrap', $GLOBALS);
	}

	public function testAnAddonWhoseInstallationFailsStaysDisabled(): void
	{
		$addon = $this->createAddon(__FUNCTION__, install: "throw new \\RuntimeException('broken');");
		$this->boot();

		$this->assertFalse($this->manager()->installAddon($addon));

		$this->assertFalse($this->manager()->isAddonEnabled($addon));
		$this->assertNull(DI::config()->get('addons', $addon));
	}

	public function testAnAddonWithAMissingListenerIsNotEnabled(): void
	{
		$addon = $this->createAddon(__FUNCTION__, listener: 'onMissing');
		$file  = 'addon/' . $addon . '/' . $addon . '.php';
		Hook::register('page_end', $file, 'kept');
		$this->boot();

		$this->assertFalse($this->manager()->installAddon($addon));

		$this->assertFalse($this->manager()->isAddonEnabled($addon));
		$this->assertArrayNotHasKey('installed', $GLOBALS['zzbootstrap'] ?? []);
		$this->assertTrue(DI::dba()->exists('hook', ['file' => $file]));
	}

	public function testTheAdminPageDoesNotRunALeftOverFileOfAnOlderVersion(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		file_put_contents('addon/' . $addon . '/' . $addon . '.php', "<?php\n\n\$GLOBALS['zzbootstrap']['leftover'] = true;\n");
		$this->loginAsAdmin();
		$module = $this->dice->create(Details::class, [[], ['addon' => $addon]]);

		try {
			(new \ReflectionMethod($module, 'post'))->invoke($module, []);
		} catch (FoundException) {
			// the page redirects after saving
		}

		$this->assertArrayNotHasKey('leftover', $GLOBALS['zzbootstrap'] ?? []);
	}

	public function testTheConsoleReportsAnAddonThatCannotBeEnabled(): void
	{
		$addon = $this->createAddon(__FUNCTION__, start: "throw new \\RuntimeException('broken');");
		$this->boot();
		$console = new Addon($this->createStub(Mode::class), DI::l10n(), $this->manager(), ['console', 'enable', $addon]);

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage($addon);

		(new \ReflectionMethod($console, 'doExecute'))->invoke($console);
	}

	public function testABrokenAddonCanBeUninstalled(): void
	{
		$addon = $this->createAddon(__FUNCTION__, start: "throw new \\RuntimeException('broken');");
		$this->enable($addon);
		$this->boot();

		$this->manager()->uninstallAddon($addon);

		$this->assertFalse($this->manager()->isAddonEnabled($addon));
		$this->assertNull(DI::config()->get('addons', $addon));
		$this->assertArrayNotHasKey('installed', $GLOBALS['zzbootstrap']);
	}

	public function testHookRowsOfTheAddonAreRemovedOnInstall(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		$file  = 'addon/' . $addon . '/' . $addon . '.php';
		Hook::register('page_end', $file, 'gone');
		$this->boot();

		$this->manager()->installAddon($addon);

		$this->assertFalse(DI::dba()->exists('hook', ['file' => $file]));
	}

	public function testHooksLeftOverByAnOlderVersionAreNotCalled(): void
	{
		$addon = $this->createAddon(__FUNCTION__);
		$file  = 'addon/' . $addon . '/' . $addon . '.php';
		file_put_contents($file, "<?php\n\nfunction {$addon}_hook(): void\n{\n\t\$GLOBALS['zzbootstrap']['hooked'] = true;\n}\n");

		Hook::callSingle('page_end', [$file, $addon . '_hook']);

		$this->assertArrayNotHasKey('zzbootstrap', $GLOBALS);
	}

	public function testTheContainerProvidesEveryService(): void
	{
		foreach (AddonManager::SERVICES as $contract => $service) {
			$this->assertInstanceOf($contract, $this->dice->create($service), $contract);
			$this->assertTrue(DiceContainer::fromBasePath(dirname(__DIR__, 3))->has($service), $contract);
		}
	}

	public function testEveryServiceContractCanBeRequested(): void
	{
		$contracts = [];

		foreach (glob('src/Contracts/Service/*.php') ?: [] as $file) {
			$contracts[] = 'Friendica\\Contracts\\Service\\' . basename($file, '.php');
		}

		// A response is returned by the HTTP client, it is no service
		$contracts = array_diff($contracts, [\Friendica\Contracts\Service\HttpResponse::class]);

		$this->assertSame([], array_values(array_diff($contracts, array_keys(AddonManager::SERVICES))));
	}
}
