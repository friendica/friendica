<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Addon;

use Friendica\Core\Hook;
use Friendica\Core\Hooks\HookEventBridge;
use Friendica\DI;
use Friendica\Event\PageEndEvent;
use Friendica\Test\FixtureTestCase;

/**
 * Pins down how addons with a <name>.php are installed, run and uninstalled
 *
 * The addons are real files in the addon folder with a name of their own per test,
 * because the functions of an addon can't be declared twice.
 */
class AddonLifecycleTest extends FixtureTestCase
{
	/** @var string[] */
	private array $addons = [];

	protected function setUp(): void
	{
		parent::setUp();

		unset($GLOBALS['zzaddonlifecycle']);

		/** @var \Friendica\Core\Event\EventDispatcher */
		$eventDispatcher = DI::eventDispatcher();
		foreach (HookEventBridge::getStaticSubscribedEvents() as $eventName => $method) {
			$eventDispatcher->addListener($eventName, [HookEventBridge::class, $method]);
		}
	}

	protected function tearDown(): void
	{
		try {
			foreach ($this->addons as $addon) {
				DI::addonHelper()->uninstallAddon($addon);
			}
		} finally {
			foreach ($this->addons as $addon) {
				$directory = 'addon/' . $addon;

				foreach (glob($directory . '/*') ?: [] as $file) {
					unlink($file);
				}

				rmdir($directory);
			}

			Hook::loadHooks();
			unset($GLOBALS['zzaddonlifecycle']);

			parent::tearDown();
		}
	}

	/**
	 * Creates an addon with a name of its own and returns the name
	 */
	private function createAddon(string $name, string $code = ''): string
	{
		// The key of the config table is short
		$addon = 'zzlifecycle' . substr(md5($name), 0, 8);

		$directory = 'addon/' . $addon;
		mkdir($directory, 0777, true);
		$this->addons[] = $addon;

		$code = str_replace('%addon%', $addon, $code);

		file_put_contents($directory . '/' . $addon . '.php', "<?php\n\n/**\n * Name: $addon\n * Description: For testing purpose only\n * Version: 1.0\n */\n\nuse Friendica\\Core\\Hook;\n\n" . $code . "\n");

		return $addon;
	}

	public function testAnExceptionWhileLoadingTheAddonIsPassedOn(): void
	{
		$addon = $this->createAddon(__FUNCTION__, "throw new \\RuntimeException('broken');");

		$this->expectException(\RuntimeException::class);

		DI::addonHelper()->installAddon($addon);
	}

	private function pageEnd(): string
	{
		Hook::loadHooks();

		return DI::eventDispatcher()->dispatch(new PageEndEvent('<body>'))->getHtml();
	}

	/** @return array{hook: string, function: string}[] */
	private function hookRows(string $addon): array
	{
		return DI::dba()->selectToArray('hook', ['hook', 'function'], ['`file` LIKE ?', "%/$addon/$addon.php"]);
	}

	private const WITH_HOOK = <<<'PHP'
		function %addon%_install()
		{
			Hook::register('page_end', 'addon/%addon%/%addon%.php', '%addon%_page_end');
		}

		function %addon%_page_end(string &$html)
		{
			$html .= '<!-- %addon% -->';
		}
		PHP;

	public function testInstallEnablesTheAddonAndRegistersItsHooks(): void
	{
		$addon = $this->createAddon(__FUNCTION__, self::WITH_HOOK);

		$this->assertTrue(DI::addonHelper()->installAddon($addon));

		$this->assertTrue(DI::addonHelper()->isAddonEnabled($addon));
		$this->assertContains($addon, DI::addonHelper()->getEnabledAddons());
		$this->assertSame([['hook' => 'page_end', 'function' => $addon . '_page_end']], $this->hookRows($addon));
	}

	public function testInstallStoresTheTimeOfTheFile(): void
	{
		$addon = $this->createAddon(__FUNCTION__, self::WITH_HOOK);

		DI::addonHelper()->installAddon($addon);

		$data = DI::config()->get('addons', $addon);
		$this->assertSame(filemtime('addon/' . $addon . '/' . $addon . '.php'), $data['last_update']);
		$this->assertFalse($data['admin']);
	}

	public function testHooksOfAnInstalledAddonRunOnTheEvent(): void
	{
		$addon = $this->createAddon(__FUNCTION__, self::WITH_HOOK);

		DI::addonHelper()->installAddon($addon);

		$this->assertSame('<body><!-- ' . $addon . ' -->', $this->pageEnd());
	}

	public function testUninstallRemovesTheAddonAndItsHooks(): void
	{
		$addon = $this->createAddon(__FUNCTION__, self::WITH_HOOK);
		DI::addonHelper()->installAddon($addon);

		DI::addonHelper()->uninstallAddon($addon);

		$this->assertFalse(DI::addonHelper()->isAddonEnabled($addon));
		$this->assertNull(DI::config()->get('addons', $addon));
		$this->assertSame([], $this->hookRows($addon));
		$this->assertSame('<body>', $this->pageEnd());
	}

	public function testUninstallCallsTheFunctionOfTheAddon(): void
	{
		$addon = $this->createAddon(__FUNCTION__, <<<'PHP'
			function %addon%_uninstall()
			{
				$GLOBALS['zzaddonlifecycle']['uninstalled'] = true;
			}
			PHP);
		DI::addonHelper()->installAddon($addon);

		DI::addonHelper()->uninstallAddon($addon);

		$this->assertTrue($GLOBALS['zzaddonlifecycle']['uninstalled']);
	}

	/**
	 * Documents the current behaviour, which is not a good one: the config entry is gone,
	 * but the hooks stay registered and the addon still counts as enabled in this request.
	 */
	public function testUninstallWhoseUninstallFunctionThrowsLeavesTheHooksBehind(): void
	{
		$addon = $this->createAddon(__FUNCTION__, self::WITH_HOOK . <<<'PHP'

			function %addon%_uninstall()
			{
				if (!empty($GLOBALS['zzaddonlifecycle']['failUninstall'])) {
					throw new \Exception('broken uninstall');
				}
			}
			PHP);
		DI::addonHelper()->installAddon($addon);
		$GLOBALS['zzaddonlifecycle']['failUninstall'] = true;

		try {
			DI::addonHelper()->uninstallAddon($addon);
			$this->fail('The exception of _uninstall is expected to propagate');
		} catch (\Exception $e) {
			$this->assertSame('broken uninstall', $e->getMessage());
		} finally {
			// the tearDown() uninstalls the addon again
			unset($GLOBALS['zzaddonlifecycle']['failUninstall']);
		}

		$this->assertNull(DI::config()->get('addons', $addon));
		$this->assertCount(1, $this->hookRows($addon));
		$this->assertTrue(DI::addonHelper()->isAddonEnabled($addon));
	}

	public function testUninstallOfAnAddonThatIsNotInstalledKeepsTheOtherAddons(): void
	{
		$installed = $this->createAddon(__FUNCTION__ . 'installed', self::WITH_HOOK);
		$other     = $this->createAddon(__FUNCTION__ . 'other', self::WITH_HOOK);
		DI::addonHelper()->installAddon($installed);

		DI::addonHelper()->uninstallAddon($other);

		$this->assertTrue(DI::addonHelper()->isAddonEnabled($installed));
		$this->assertSame([['hook' => 'page_end', 'function' => $installed . '_page_end']], $this->hookRows($installed));
	}

	public function testInstallOfAnAddonWithoutFileIsRefused(): void
	{
		$this->assertFalse(DI::addonHelper()->installAddon('zzlifecyclemissing'));

		$this->assertFalse(DI::addonHelper()->isAddonEnabled('zzlifecyclemissing'));
	}

	public function testInstallOfAnAddonWithAnErrorInTheFileIsRefused(): void
	{
		$addon = $this->createAddon(__FUNCTION__, "throw new \\Error('broken');");

		$this->assertFalse(DI::addonHelper()->installAddon($addon));

		$this->assertFalse(DI::addonHelper()->isAddonEnabled($addon));
		$this->assertNull(DI::config()->get('addons', $addon));
	}

	public function testInstallOfAnAddonWhoseInstallFunctionThrowsIsNotEnabled(): void
	{
		$addon = $this->createAddon(__FUNCTION__, <<<'PHP'
			function %addon%_install()
			{
				throw new \RuntimeException('install failed');
			}
			PHP);

		try {
			DI::addonHelper()->installAddon($addon);
			$this->fail('The exception of the addon must not be caught');
		} catch (\RuntimeException $e) {
			$this->assertSame('install failed', $e->getMessage());
		}

		$this->assertFalse(DI::addonHelper()->isAddonEnabled($addon));
		$this->assertNull(DI::config()->get('addons', $addon));
	}

	public function testAddonsWithAdminSettingsAreFound(): void
	{
		$withAdmin    = $this->createAddon(__FUNCTION__ . 'admin', 'function %addon%_addon_admin() { return ""; }');
		$withoutAdmin = $this->createAddon(__FUNCTION__ . 'plain', self::WITH_HOOK);
		DI::addonHelper()->installAddon($withAdmin);
		DI::addonHelper()->installAddon($withoutAdmin);

		$found = DI::addonHelper()->getEnabledAddonsWithAdminSettings();

		$this->assertContains($withAdmin, $found);
		$this->assertNotContains($withoutAdmin, $found);
	}

	public function testReloadInstallsAModifiedAddonAgain(): void
	{
		$addon = $this->createAddon(__FUNCTION__, <<<'PHP'
			function %addon%_install()
			{
				$GLOBALS['zzaddonlifecycle']['installed'] = ($GLOBALS['zzaddonlifecycle']['installed'] ?? 0) + 1;
			}
			PHP);
		DI::addonHelper()->installAddon($addon);
		DI::config()->set('addons', $addon, ['last_update' => 1, 'admin' => false]);

		DI::addonHelper()->reloadAddons();

		$this->assertSame(2, $GLOBALS['zzaddonlifecycle']['installed']);
		$this->assertSame(filemtime('addon/' . $addon . '/' . $addon . '.php'), DI::config()->get('addons', $addon)['last_update']);
	}

	public function testReloadKeepsAnUnmodifiedAddon(): void
	{
		$addon = $this->createAddon(__FUNCTION__, <<<'PHP'
			function %addon%_install()
			{
				$GLOBALS['zzaddonlifecycle']['installed'] = ($GLOBALS['zzaddonlifecycle']['installed'] ?? 0) + 1;
			}
			PHP);
		DI::addonHelper()->installAddon($addon);

		DI::addonHelper()->reloadAddons();

		$this->assertSame(1, $GLOBALS['zzaddonlifecycle']['installed']);
	}

	public function testTheAvailableAddonsContainTheAddonsOnTheDisk(): void
	{
		$addon = $this->createAddon(__FUNCTION__, self::WITH_HOOK);

		$this->assertContains($addon, DI::addonHelper()->getAvailableAddons());
	}

	public function testTheInformationComesFromTheCommentOfTheFile(): void
	{
		$addon = $this->createAddon(__FUNCTION__, self::WITH_HOOK);

		$info = DI::addonHelper()->getAddonInfo($addon);

		$this->assertSame($addon, $info->getName());
		$this->assertSame('1.0', $info->getVersion());
	}
}
