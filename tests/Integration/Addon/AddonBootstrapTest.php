<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Addon;

use Friendica\Core\Container;
use Friendica\Core\Hook;
use Friendica\DI;
use Friendica\Event\PageEndEvent;
use Friendica\Test\FixtureTestCase;

/**
 * The lifecycle of an addon that only has a bootstrap.php
 */
class AddonBootstrapTest extends FixtureTestCase
{
	private const ADDON = 'zzbootstrapaddon';

	protected function setUp(): void
	{
		parent::setUp();

		unset($GLOBALS[self::ADDON]);

		mkdir('addon/' . self::ADDON, 0777, true);
		file_put_contents('addon/' . self::ADDON . '/bootstrap.php', <<<'PHP'
			<?php

			/**
			 * Name: Bootstrap test
			 * Description: For testing purpose only
			 * Version: 1.0
			 */

			use Friendica\Contracts\Addon\AddonBootstrap;
			use Friendica\Contracts\Addon\InstallableAddon;
			use Friendica\Contracts\Addon\JobProvider;
			use Friendica\Contracts\Event\AddonStartEvent;
			use Friendica\Contracts\Event\PageEndEvent;
			use Friendica\Contracts\Service\Config;

			return new class () implements AddonBootstrap, InstallableAddon, JobProvider {
				private Config $config;

				public function getRequiredDependencies(): array
				{
					return [Config::class];
				}

				public function getSubscribedEvents(): array
				{
					return [PageEndEvent::NAME => 'onPageEnd'];
				}

				public function getJobs(): array
				{
					return ['greet' => 'greet'];
				}

				public function initAddon(AddonStartEvent $event): void
				{
					$this->config = $event->getContainer()->get(Config::class);
				}

				public function onPageEnd(PageEndEvent $event): void
				{
					$event->setHtml($event->getHtml() . $this->config->get('config', 'sitename'));
				}

				public function greet(string $name): void
				{
					$GLOBALS['zzbootstrapaddon']['greeted'] = $name;
				}

				public function install(): void
				{
					$GLOBALS['zzbootstrapaddon']['installed'] = true;
				}

				public function uninstall(): void
				{
					$GLOBALS['zzbootstrapaddon']['installed'] = false;
				}
			};
			PHP);
	}

	protected function tearDown(): void
	{
		try {
			$this->boot();
			DI::addonHelper()->uninstallAddon(self::ADDON);
		} finally {
			unlink('addon/' . self::ADDON . '/bootstrap.php');
			rmdir('addon/' . self::ADDON);
			unset($GLOBALS[self::ADDON]);

			parent::tearDown();
		}
	}

	private function boot(): void
	{
		/** @var \Friendica\Core\Event\EventDispatcher $dispatcher */
		$dispatcher = DI::eventDispatcher();
		$container  = $this->createStub(Container::class);
		$container->method('create')->willReturnCallback(fn (string $name): object => $this->dice->create($name));

		DI::addonHelper()->bootAddons($container, $dispatcher);
	}

	private function pageEnd(): string
	{
		/** @var \Friendica\Core\Event\EventDispatcher $dispatcher */
		$dispatcher = DI::eventDispatcher();
		$this->boot();

		return $dispatcher->dispatch(new PageEndEvent('<body>'))->getHtml();
	}

	public function testAnInstalledAddonListensAndRunsItsJobs(): void
	{
		DI::config()->set('config', 'sitename', 'My node');
		$this->boot();

		$this->assertTrue(DI::addonHelper()->installAddon(self::ADDON));
		DI::addonHelper()->runJob(self::ADDON, 'greet', ['world']);

		$this->assertTrue($GLOBALS[self::ADDON]['installed']);
		$this->assertSame('<body>My node', $this->pageEnd());
		$this->assertSame('world', $GLOBALS[self::ADDON]['greeted']);
		$this->assertContains(self::ADDON, DI::addonHelper()->getAvailableAddons());
		$this->assertSame('Bootstrap test', DI::addonHelper()->getAddonInfo(self::ADDON)->getName());
	}

	public function testHookRowsOfTheAddonAreRemovedOnInstall(): void
	{
		$file = 'addon/' . self::ADDON . '/' . self::ADDON . '.php';
		Hook::register('page_end', $file, 'gone');
		$this->boot();

		DI::addonHelper()->installAddon(self::ADDON);

		$this->assertFalse(DI::dba()->exists('hook', ['file' => $file]));
	}
}
