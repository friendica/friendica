<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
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
use Friendica\Core\Hooks\HookRegistry;
use Friendica\Core\Hooks\Repository\Hook;
use Friendica\Core\Storage\Exception\StorageException;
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

		$addonManager = $this->createHelper($root->url());

		$info = $addonManager->getAddonInfo('helloaddon');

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

		$addonManager = $this->createHelper($root->url());

		$this->expectException(InvalidAddonException::class);
		$this->expectExceptionMessage('Could not find valid comment block in addon file:');

		$addonManager->getAddonInfo('helloaddon');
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

		$addonManager = $this->createHelper($root->url());

		$this->assertSame(['foo' => 'bar'], $addonManager->getAddonDependencyConfig('helloaddon'));
	}

	public function testGetAddonDependencyConfigWithoutConfigFileReturnsEmptyArray(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [],
		]);

		$addonManager = $this->createHelper($root->url());

		$this->assertSame([], $addonManager->getAddonDependencyConfig('helloaddon'));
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

		$addonManager = $this->createHelper($root->url());

		$this->expectException(AddonInvalidConfigFileException::class);
		$this->expectExceptionMessageMatches('#Error loading config file .+/helloaddon/static/dependencies\.config\.php#');

		$addonManager->getAddonDependencyConfig('helloaddon');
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

		$addonManager = $this->createHelper($root->url(), config: $config);

		$this->assertSame([], $addonManager->getEnabledAddons());
		$this->assertFalse($addonManager->isAddonEnabled('helloaddon'));

		$addonManager->loadAddons();

		$this->assertSame(['helloaddon'], $addonManager->getEnabledAddons());
		$this->assertTrue($addonManager->isAddonEnabled('helloaddon'));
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

		$addonManager = $this->createHelper($root->url(), config: $config);

		$this->assertSame(['helloaddon'], $addonManager->getVisibleEnabledAddons());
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

		$addonManager = $this->createHelper($root->url(), config: $config);

		$this->assertSame(['addonwithadminsettings'], $addonManager->getEnabledAddonsWithAdminSettings());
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

		$addonManager = $this->createHelper($root->url());

		$this->assertSame(['helloaddon'], $addonManager->getAvailableAddons());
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

		$addonManager = $this->createHelper($root->url(), config: $config);
		$addonManager->loadAddons();

		$this->assertSame(['helloaddon'], $addonManager->getAvailableAddons());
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

		$addonManager = $this->createHelper($root->url());

		$addonManager->installAddon($addonName);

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

		$addonManager = $this->createHelper($root->url());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Addon installed');

		$addonManager->installAddon($addonName);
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

		$addonManager = $this->createHelper($root->url(), config: $config);

		$addonManager->installAddon('helloaddon');
	}

	public function testInstallAddonEnablesAddon(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$addonManager = $this->createHelper($root->url());

		$this->assertSame([], $addonManager->getEnabledAddons());

		$this->assertTrue($addonManager->installAddon('helloaddon'));

		$this->assertSame(['helloaddon'], $addonManager->getEnabledAddons());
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

		$addonManager = $this->createHelper($root->url());

		$addonManager->uninstallAddon($addonName);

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

		$addonManager = $this->createHelper($root->url());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Addon uninstalled');

		$addonManager->uninstallAddon($addonName);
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

		$addonManager = $this->createHelper($root->url(), database: $database);

		$addonManager->uninstallAddon('helloaddon');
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

	public function testUninstallAddonWithAnErrorInTheFilePropagatesIt(): void
	{
		$addonName = 'uninstallbrokenfile';

		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			$addonName => [
				$addonName . '.php' => "<?php\nthrow new \\Error('broken');",
			],
		]);

		$this->expectException(\Error::class);
		$this->expectExceptionMessage('broken');

		$this->createHelper($root->url())->uninstallAddon($addonName);
	}

	public function testInstallAddonWithAnErrorInTheFileLogsTheReason(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'installbrokenfile' => [
				'installbrokenfile.php' => "<?php\nthrow new \\Error('broken');",
			],
		]);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('Addon {addon} could not be loaded', $this->callback(static fn (array $context): bool => $context['exception']->getMessage() === 'broken'));

		$this->assertFalse($this->createHelper($root->url(), logger: $logger)->installAddon('installbrokenfile'));
	}

	public function testInstallAddonWithAnUnreadableFileReturnsFalse(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'lockedaddon' => [
				'lockedaddon.php' => '<?php',
			],
		]);
		$root->getChild('lockedaddon/lockedaddon.php')->chmod(0000);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->never())->method('set');

		$addonManager = $this->createHelper($root->url(), config: $config);

		$this->assertFalse($addonManager->installAddon('lockedaddon'));
		$this->assertSame([], $addonManager->getEnabledAddons());
	}

	public function testUninstallAddonWithAnUnreadableFileStillRemovesTheAddon(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'lockedaddon' => [
				'lockedaddon.php' => '<?php',
			],
		]);
		$root->getChild('lockedaddon/lockedaddon.php')->chmod(0000);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->once())->method('delete')->with('addons', 'lockedaddon');

		$this->createHelper($root->url(), config: $config)->uninstallAddon('lockedaddon');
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

		$addonManager = $this->createHelper($root->url(), config: $config);

		$addonManager->loadAddons();

		$this->assertSame(['helloaddon'], $addonManager->getEnabledAddons());

		$addonManager->uninstallAddon('helloaddon');

		$this->assertSame([], $addonManager->getEnabledAddons());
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

		$addonManager = $this->createHelper($root->url(), config: $config);

		$addonManager->loadAddons();

		$addonManager->uninstallAddon('disabledaddon');

		$this->assertSame(['helloaddon', 'otheraddon'], $addonManager->getEnabledAddons());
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

		$addonManager = $this->createHelper($root->url(), config: $config);

		$addonManager->loadAddons();

		$this->assertSame([$addonName], $addonManager->getEnabledAddons());

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Addon reinstalled');

		$addonManager->reloadAddons();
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

	public function testUninstallAddonKeepsAddonEnabledIfUninstallFunctionThrows(): void
	{
		$addonName = __FUNCTION__;

		$root = $this->createAddonWithFailingUninstall($addonName);

		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturn([$addonName => ['last_update' => 0, 'admin' => false]]);
		$config->expects($this->never())->method('delete');

		$database = $this->createMock(Database::class);
		$database->expects($this->never())->method('delete');

		$addonManager = $this->createHelper($root->url(), database: $database, config: $config);

		$addonManager->loadAddons();

		try {
			$addonManager->uninstallAddon($addonName);
			$this->fail('The exception of the uninstall function was swallowed');
		} catch (StorageException $exception) {
			$this->assertSame('Backend in use', $exception->getMessage());
		}

		$this->assertSame([$addonName], $addonManager->getEnabledAddons());
	}

	public function testUninstallAddonRemovesAddonFromConfig(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, [
			'helloaddon' => [
				'helloaddon.php' => '<?php',
			],
		]);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects($this->once())->method('delete')->with('addons', 'helloaddon');

		$addonManager = $this->createHelper($root->url(), config: $config);

		$addonManager->uninstallAddon('helloaddon');
	}

	public function testUninstallAddonKeepsOtherAddonsIfAddonIsNotEnabled(): void
	{
		$root = vfsStream::setup(__FUNCTION__ . '_addons', 0777, []);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn(['otheraddon' => ['last_update' => 0, 'admin' => false]]);

		$addonManager = $this->createHelper($root->url(), config: $config);

		$addonManager->loadAddons();
		$addonManager->uninstallAddon('missingaddon');

		$this->assertSame(['otheraddon'], $addonManager->getEnabledAddons());
	}

	public function testReloadAddonsInstallsAddonIfUninstallFunctionThrows(): void
	{
		$addonName = __FUNCTION__;

		$root = $this->createAddonWithFailingUninstall($addonName);
		$root->getChild($addonName . '/' . $addonName . '.php')->lastModified(1234567890);

		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturn([$addonName => ['last_update' => 0, 'admin' => false]]);
		// The new timestamp prevents that the next reload tries it again
		$config->expects($this->once())->method('set')->with(
			'addons',
			$addonName,
			['last_update' => 1234567890, 'admin' => false],
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		// Hooks that the new version doesn't register anymore must not stay
		$database = $this->createMock(Database::class);
		$database->expects($this->once())->method('delete')->with('hook', ['`file` LIKE ?', "%/$addonName/$addonName.php"]);

		$addonManager = $this->createHelper($root->url(), database: $database, config: $config, logger: $logger);

		$addonManager->loadAddons();
		$addonManager->reloadAddons();

		$this->assertSame([$addonName], $addonManager->getEnabledAddons());
	}

	private function createAddonWithFailingUninstall(string $addonName): vfsStreamDirectory
	{
		return vfsStream::setup($addonName . '_addons', 0777, [
			$addonName => [
				$addonName . '.php' => <<<PHP
					<?php
					function {$addonName}_uninstall()
					{
						throw new \Friendica\Core\Storage\Exception\StorageException("Backend in use");
					}
					PHP,
			],
		]);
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
		?LoggerInterface $logger = null,
	): AddonHelper {
		return new AddonManager(
			new AddonFactory($addonPath),
			new HookRegistry(new Hook($database ?? $this->createStub(Database::class)), $this->createStub(ICanCache::class)),
			$config ?? $this->createStub(IManageConfigValues::class),
			$logger ?? $this->createStub(LoggerInterface::class),
			$this->createStub(Profiler::class),
		);
	}
}
