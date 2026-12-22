<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Service\Addon;

use Exception;
use Friendica\Core\Addon\AddonHelper;
use Friendica\Core\Addon\AddonInfo;
use Friendica\Core\Addon\Exception\AddonInvalidConfigFileException;
use Friendica\Core\Addon\Exception\InvalidAddonException;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Database\Database;
use Friendica\Service\Addon\AddonFactory;
use Friendica\Service\Addon\AddonManager;
use Friendica\Util\Profiler;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AddonManagerTest extends TestCase
{
	public function testGetAddonInfoReturnsAddonInfo(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => <<<PHP
					<?php
					/**
					 * Name: Hello Addon
					 * Description: For testing purpose only
					 * Version: 1.0
					 * Author: Artur Weigandt <dont-mail-me@example.com>
					 */
					PHP,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$info = $addonManagerHelper->getAddonInfo('helloaddon');

		$this->assertInstanceOf(AddonInfo::class, $info); // @phpstan-ignore method.alreadyNarrowedType

		$this->assertEquals('Hello Addon', $info->getName());
	}

	public function testGetAddonInfoThrowsInvalidAddonException(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => <<<PHP
					<?php
					// This is not a valid addon comment section
					PHP,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->expectException(InvalidAddonException::class);
		$this->expectExceptionMessage('Could not find valid comment block in addon file:');

		$addonManagerHelper->getAddonInfo('helloaddon');
	}

	public function testGetAddonDependencyConfigReturnsArray(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'static' => [
					'dependencies.config.php' => <<<PHP
					<?php
					return [
						'foo' => 'bar',
					];
					PHP,
				],
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->assertSame(['foo' => 'bar'], $addonManagerHelper->getAddonDependencyConfig('helloaddon'));
	}

	public function testGetAddonDependencyConfigWithoutConfigFileReturnsEmptyArray(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->assertSame([], $addonManagerHelper->getAddonDependencyConfig('helloaddon'));
	}

	public function testGetAddonDependencyConfigWithoutReturningAnArrayThrowsException(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'static' => [
					'dependencies.config.php' => '<?php return null;',
				],
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->expectException(AddonInvalidConfigFileException::class);
		$this->expectExceptionMessageMatches('#Error loading config file .+/helloaddon/static/dependencies\.config\.php#');

		$addonManagerHelper->getAddonDependencyConfig('helloaddon');
	}

	public function testEnabledAddons(): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn([
			'helloaddon' => [
				'last_update' => 1738760499,
				'admin'       => false,
			],
		]);

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, []);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);

		$this->assertSame([], $addonManagerHelper->getEnabledAddons());
		$this->assertFalse($addonManagerHelper->isAddonEnabled('helloaddon'));

		$addonManagerHelper->loadAddons();

		$this->assertSame(['helloaddon'], $addonManagerHelper->getEnabledAddons());
		$this->assertTrue($addonManagerHelper->isAddonEnabled('helloaddon'));
	}

	public function testGetVisibleEnabledAddons(): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn([
			'helloaddon' => [
				'last_update' => 1738760499,
				'admin'       => false,
			],
		]);

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, []);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);

		$this->assertSame(['helloaddon'], $addonManagerHelper->getVisibleEnabledAddons());
	}

	public function testGetEnabledAddonsWithAdminSettings(): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn([
			'helloaddon' => [
				'last_update' => 1738760499,
				'admin'       => false,
			],
			'addonwithadminsettings' => [
				'last_update' => 1738760499,
				'admin'       => true,
			],
		]);

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, []);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);

		$this->assertSame(['addonwithadminsettings'], $addonManagerHelper->getEnabledAddonsWithAdminSettings());
	}

	public function testGetAvailableAddons(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => <<<PHP
					<?php
					/**
					 * Name: Hello Addon
					 * Description: For testing purpose only
					 * Version: 1.0
					 * Author: Artur Weigandt <dont-mail-me@example.com>
					 */
					PHP,
			],
			'invalidaddon' => [
				'invalidaddon.php' => 'This addon should not be loaded, because it does not contain a valid comment section.',
			],
			'.hidden' => [
				'.hidden.php' => 'This folder should be ignored',
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->assertSame(['helloaddon'], $addonManagerHelper->getAvailableAddons());
	}

	public function testGetAvailableAddonsHidesUnsupportedAddons(): void
	{
		$root = $this->createUnsupportedAddon(__FUNCTION__);

		$this->assertSame([], $this->createHelper($root->url())->getAvailableAddons());
	}

	public function testGetAvailableAddonsShowsUnsupportedAddonsIfConfigured(): void
	{
		$root = $this->createUnsupportedAddon(__FUNCTION__);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(
			static fn (string $category, ?string $key = null): ?true => $key === 'show_unsupported_addons' ? true : null,
		);

		$this->assertSame(['helloaddon'], $this->createHelper($root->url(), config: $config)->getAvailableAddons());
	}

	public function testGetAvailableAddonsShowsUnsupportedAddonsThatAreEnabled(): void
	{
		$root = $this->createUnsupportedAddon(__FUNCTION__);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(
			static fn (string $category, ?string $key = null): ?array => $category === 'addons' && $key === null ? ['helloaddon' => ['last_update' => 1234567890, 'admin' => false]] : null,
		);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);
		$addonManagerHelper->loadAddons();

		$this->assertSame(['helloaddon'], $addonManagerHelper->getAvailableAddons());
	}

	public function testInstallAddonIncludesAddonFile(): void
	{
		// We need a unique name for the addon to avoid conflicts
		// with other tests that may define the same install function.
		$addonName = __FUNCTION__;

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			$addonName => [
				$addonName . '.php' => <<<PHP
					<?php
					function {$addonName}_install()	{}
					PHP,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$addonManagerHelper->installAddon($addonName);

		$this->assertTrue(function_exists($addonName . '_install'));
	}

	public function testInstallAddonCallsInstallFunction(): void
	{
		// We need a unique name for the addon to avoid conflicts
		// with other tests that may define the same install function.
		$addonName = __FUNCTION__;

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			$addonName => [
				$addonName . '.php' => <<<PHP
					<?php
					function {$addonName}_install()
					{
						throw new \Exception("Addon installed");
					}
					PHP,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Addon installed');

		$addonManagerHelper->installAddon($addonName);
	}

	public function testInstallAddonUpdatesConfig(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$root->getChild('helloaddon/helloaddon.php')->lastModified(1234567890);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->once())->method('set')->with(
			'addons',
			'helloaddon',
			['last_update' => 1234567890, 'admin' => false],
		);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);

		$addonManagerHelper->installAddon('helloaddon');
	}

	public function testInstallAddonEnablesAddon(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->assertSame([], $addonManagerHelper->getEnabledAddons());

		$this->assertTrue($addonManagerHelper->installAddon('helloaddon'));

		$this->assertSame(['helloaddon'], $addonManagerHelper->getEnabledAddons());
	}
	public function testUninstallAddonIncludesAddonFile(): void
	{
		// We need a unique name for the addon to avoid conflicts
		// with other tests that may define the same install function.
		$addonName = __FUNCTION__;

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			$addonName => [
				$addonName . '.php' => <<<PHP
					<?php
					function {$addonName}_uninstall()	{}
					PHP,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$addonManagerHelper->uninstallAddon($addonName);

		$this->assertTrue(function_exists($addonName . '_uninstall'));
	}

	public function testUninstallAddonCallsUninstallFunction(): void
	{
		// We need a unique name for the addon to avoid conflicts
		// with other tests that may define the same install function.
		$addonName = __FUNCTION__;

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			$addonName => [
				$addonName . '.php' => <<<PHP
					<?php
					function {$addonName}_uninstall()
					{
						throw new \Exception("Addon uninstalled");
					}
					PHP,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Addon uninstalled');

		$addonManagerHelper->uninstallAddon($addonName);
	}

	public function testUninstallAddonRemovesHooksFromDatabase(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$database = $this->createMock(Database::class);
		$database->expects($this->once())
			->method('delete')
			->with(
				'hook',
				['`file` LIKE ?', '%/helloaddon/helloaddon.php'],
			);

		$addonManagerHelper = $this->createHelper($root->url(), database: $database);

		$addonManagerHelper->uninstallAddon('helloaddon');
	}

	public function testUninstallAddonWithoutFileStillRemovesConfigAndHooks(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons');

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->once())->method('delete')->with('addons', 'removedaddon');

		$database = $this->createMock(Database::class);
		$database->expects($this->once())
			->method('delete')
			->with('hook', ['`file` LIKE ?', '%/removedaddon/removedaddon.php']);

		$this->createHelper($root->url(), database: $database, config: $config)->uninstallAddon('removedaddon');
	}

	public function testUninstallAddonDisablesAddon(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn([
			'helloaddon' => [
				'last_update' => 1234567890,
				'admin'       => false,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);

		$addonManagerHelper->loadAddons();

		$this->assertSame(['helloaddon'], $addonManagerHelper->getEnabledAddons());

		$addonManagerHelper->uninstallAddon('helloaddon');

		$this->assertSame([], $addonManagerHelper->getEnabledAddons());
	}

	public function testUninstallAddonKeepsOtherEnabledAddons(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
			'otheraddon' => [
				'otheraddon.php' => '<?php',
			],
			'disabledaddon' => [
				'disabledaddon.php' => '<?php',
			],
		]);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn([
			'helloaddon' => [
				'last_update' => 1234567890,
				'admin'       => false,
			],
			'otheraddon' => [
				'last_update' => 1234567890,
				'admin'       => false,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);

		$addonManagerHelper->loadAddons();

		$addonManagerHelper->uninstallAddon('disabledaddon');

		$this->assertSame(['helloaddon', 'otheraddon'], $addonManagerHelper->getEnabledAddons());
	}

	public function testUninstallAddonClearsTheRouterCacheIfHooksWereRemoved(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$database = $this->createStub(Database::class);
		$database->method('delete')->willReturn(true);

		$cache = $this->createMock(ICanCache::class);
		$cache->expects($this->once())->method('delete')->with('routerDispatchData');

		$this->createHelper($root->url(), database: $database, cache: $cache)->uninstallAddon('helloaddon');
	}

	public function testUninstallAddonKeepsTheRouterCacheIfTheDeleteQueryFails(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$database = $this->createStub(Database::class);
		$database->method('delete')->willReturn(false);

		$cache = $this->createMock(ICanCache::class);
		$cache->expects($this->never())->method('delete');

		$this->createHelper($root->url(), database: $database, cache: $cache)->uninstallAddon('helloaddon');
	}

	public function testReloadAddonsInstallsAddon(): void
	{
		// We need a unique name for the addon to avoid conflicts
		// with other tests that may define the same install function.
		$addonName = __FUNCTION__;

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			$addonName => [
				$addonName . '.php' => <<<PHP
					<?php
					function {$addonName}_install()
					{
						throw new \Exception("Addon reinstalled");
					}
					PHP,
			],
		]);

		$root->getChild($addonName . '/' . $addonName . '.php')->lastModified(1234567890);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn([
			$addonName => [
				'last_update' => 0,
				'admin'       => false,
			],
		]);

		$addonManagerHelper = $this->createHelper($root->url(), config: $config);

		$addonManagerHelper->loadAddons();

		$this->assertSame([$addonName], $addonManagerHelper->getEnabledAddons());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Addon reinstalled');

		$addonManagerHelper->reloadAddons();
	}

	public function testInstallAddonWithoutAddonFileReturnsFalse(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, ['helloaddon' => []]);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->never())->method('set');

		$this->assertFalse($this->createHelper($root->url(), config: $config)->installAddon('helloaddon'));
	}

	public function testInstallAddonWithBrokenAddonFileReturnsFalse(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'brokenaddon' => ['brokenaddon.php' => '<?php this is not php'],
		]);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->never())->method('set');

		$this->assertFalse($this->createHelper($root->url(), config: $config)->installAddon('brokenaddon'));
	}

	public function testInstallAddonStoresAdminSettingsFlag(): void
	{
		$addonName = __FUNCTION__;

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			$addonName => [$addonName . '.php' => "<?php function {$addonName}_addon_admin() {}"],
		]);
		$root->getChild($addonName . '/' . $addonName . '.php')->lastModified(1234567890);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->once())->method('set')->with('addons', $addonName, ['last_update' => 1234567890, 'admin' => true]);

		$this->createHelper($root->url(), config: $config)->installAddon($addonName);
	}

	public function testLoadAddonsSkipsDisabledEntries(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, []);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn(['enabled' => ['admin' => false], 'disabled' => null]);

		$helper = $this->createHelper($root->url(), config: $config);
		$helper->loadAddons();

		$this->assertSame(['enabled'], $helper->getEnabledAddons());
	}

	public function testReloadAddonsSkipsUnmodifiedAddon(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => ['helloaddon.php' => '<?php'],
		]);
		$root->getChild('helloaddon/helloaddon.php')->lastModified(1234567890);

		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturn(['helloaddon' => ['last_update' => 1234567890, 'admin' => false]]);
		$config->expects($this->never())->method('delete');
		$config->expects($this->never())->method('set');

		$this->createHelper($root->url(), config: $config)->reloadAddons();
	}

	private function createUnsupportedAddon(string $name): vfsStreamDirectory
	{
		return vfsStream::setup($name . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => <<<PHP
					<?php
					/**
					 * Name: Hello Addon
					 * Description: For testing purpose only
					 * Version: 1.0
					 * Status: Unsupported
					 */
					PHP,
			],
		]);
	}

	private function createHelper(
		string $addonPath,
		?Database $database = null,
		?IManageConfigValues $config = null,
		?ICanCache $cache = null,
	): AddonHelper {
		return new AddonManager(
			new AddonFactory($addonPath),
			$database ?? $this->createStub(Database::class),
			$config   ?? $this->createStub(IManageConfigValues::class),
			$cache    ?? $this->createStub(ICanCache::class),
			$this->createStub(LoggerInterface::class),
			$this->createStub(Profiler::class),
		);
	}
}
