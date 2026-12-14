<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Service\Addon;

use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Container;
use Friendica\Core\Event\EventDispatcher;
use Friendica\Database\Database;
use Friendica\Event\PageEndEvent;
use Friendica\Service\Addon\AddonManager;
use Friendica\Util\Profiler;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AddonManagerTest extends TestCase
{
	public function testBootAddonsRegistersListeners(): void
	{
		$dispatcher = new EventDispatcher();

		$this->createManager(dirname(__DIR__, 3) . '/Util', ['helloaddon'])->bootAddons($this->createContainer(), $dispatcher);

		$this->assertSame('<body><p>Hello, World!</p>', $dispatcher->dispatch(new PageEndEvent('<body>'))->getHtml());
	}

	public function testBootAddonsTwiceRegistersListenersOnce(): void
	{
		$dispatcher = new EventDispatcher();
		$manager    = $this->createManager(dirname(__DIR__, 3) . '/Util', ['helloaddon']);

		$manager->bootAddons($this->createContainer(), $dispatcher);
		$manager->bootAddons($this->createContainer(), $dispatcher);

		$this->assertCount(1, $dispatcher->getListeners(PageEndEvent::NAME));
	}

	public static function dataBrokenAddons(): array
	{
		$bootstrap = static fn (string $services, string $events): string => <<<PHP
			<?php
			return new class implements \\Friendica\\Addon\\AddonBootstrap {
				public function getRequiredDependencies(): array { return $services; }
				public function getSubscribedEvents(): array { return $events; }
				public function initAddon(\\Friendica\\Addon\\Event\\AddonStartEvent \$event): void {}
				public function listen(): void {}
			};
			PHP;

		$pageEnd = "['" . PageEndEvent::NAME . "' => 'listen']";

		return [
			'syntax error'            => ['<?php this is not php'],
			'wrong return value'      => ['<?php return null;'],
			'service is not allowed'  => [$bootstrap('[\\Friendica\\Database\\Database::class]', $pageEnd)],
			'listener does not exist' => [$bootstrap('[]', "['" . PageEndEvent::NAME . "' => 'missing']")],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataBrokenAddons')]
	public function testBrokenAddonIsSkippedAndLogged(string $code): void
	{
		$root = vfsStream::setup('addons', 0777, ['brokenaddon' => ['bootstrap.php' => $code]]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$dispatcher = new EventDispatcher();

		$this->createManager($root->url(), ['brokenaddon'], logger: $logger)->bootAddons($this->createContainer(), $dispatcher);

		$this->assertSame([], $dispatcher->getListeners(PageEndEvent::NAME));
	}

	public function testInstallAndUninstallAddonWithBootstrapFile(): void
	{
		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->once())->method('set')->with(
			'addons',
			'helloaddon',
			['last_update' => filemtime(dirname(__DIR__, 3) . '/Util/helloaddon/bootstrap.php'), 'admin' => false],
		);
		$config->expects($this->once())->method('delete')->with('addons', 'helloaddon');

		$logged = [];
		$logger = $this->createStub(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(function (string $message) use (&$logged): void {
			$logged[] = $message;
		});

		$manager = $this->createManager(dirname(__DIR__, 3) . '/Util', [], $config);
		$manager->bootAddons($this->createContainer($logger), new EventDispatcher());

		$this->assertTrue($manager->addonExists('helloaddon'));
		$this->assertSame('Hello Addon', $manager->getAddonInfo('helloaddon')->getName());
		$this->assertTrue($manager->installAddon('helloaddon'));
		$this->assertTrue($manager->isAddonEnabled('helloaddon'));

		$manager->uninstallAddon('helloaddon');

		$this->assertFalse($manager->isAddonEnabled('helloaddon'));
		$this->assertSame(['HelloAddon installed', 'HelloAddon uninstalled'], $logged);
	}

	public function testUninstallAddonThatIsNotEnabledKeepsTheOthers(): void
	{
		$manager = $this->createManager(vfsStream::setup('addons')->url(), ['first']);

		$manager->uninstallAddon('other');

		$this->assertSame(['first'], $manager->getEnabledAddons());
	}

	public function testRunJobCallsTheJobOfTheAddon(): void
	{
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with('Hello, World');

		$manager = $this->createManager(dirname(__DIR__, 3) . '/Util', ['helloaddon']);
		$manager->bootAddons($this->createContainer($logger), new EventDispatcher());

		$manager->runJob('helloaddon', 'greet', ['World']);
	}

	public static function dataDroppedJobs(): array
	{
		return [
			'addon is not enabled' => [[], 'greet', 'notice'],
			'job is not declared'  => [['helloaddon'], 'missing', 'warning'],
		];
	}

	/**
	 * @param string[] $enabled
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataDroppedJobs')]
	public function testRunJobDropsTheJobAndLogsIt(array $enabled, string $job, string $level): void
	{
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method($level);
		$logger->expects($this->never())->method('info');

		$manager = $this->createManager(dirname(__DIR__, 3) . '/Util', $enabled, logger: $logger);
		$manager->bootAddons($this->createContainer($logger), new EventDispatcher());

		$manager->runJob('helloaddon', $job, ['World']);
	}

	/**
	 * @param string[] $enabled
	 */
	private function createManager(string $addonPath, array $enabled, ?IManageConfigValues $config = null, ?LoggerInterface $logger = null): AddonManager
	{
		if ($config === null) {
			$config = $this->createStub(IManageConfigValues::class);
			$config->method('get')->willReturn(array_fill_keys($enabled, ['admin' => false]));
		}

		$manager = new AddonManager(
			$addonPath,
			$this->createStub(Database::class),
			$config,
			$this->createStub(ICanCache::class),
			$logger ?? $this->createStub(LoggerInterface::class),
			$this->createStub(Profiler::class),
		);
		$manager->loadAddons();

		return $manager;
	}

	private function createContainer(?LoggerInterface $logger = null): Container
	{
		$container = $this->createStub(Container::class);
		$container->method('create')->willReturn($logger ?? $this->createStub(LoggerInterface::class));

		return $container;
	}
}
