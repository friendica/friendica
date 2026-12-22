<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Service\Addon;

use Friendica\Service\Addon\LegacyAddonProxy;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamWrapper;
use PHPUnit\Framework\TestCase;

class LegacyAddonProxyTest extends TestCase
{
	/**
	 * The functions of an addon can't be declared twice, so every test uses an addon of its own
	 */
	private function createProxy(string $addonId, string $code): LegacyAddonProxy
	{
		$root = vfsStream::setup($addonId . '_addons', 0777, [
			$addonId => [$addonId . '.php' => "<?php\n" . str_replace('%addon%', $addonId, $code)],
		]);

		return new LegacyAddonProxy($addonId, $root->url() . '/' . $addonId . '/' . $addonId . '.php');
	}

	public function testLoadOfAMissingFileGivesFalse(): void
	{
		$addon = new LegacyAddonProxy('missing', 'vfs://nowhere/missing/missing.php');

		$this->assertFalse($addon->load());
	}

	public function testLoadOfAnUnreadableFileGivesFalse(): void
	{
		$addon = $this->createProxy('legacyproxylocked', '');
		vfsStream::url('x');
		$root = vfsStreamWrapper::getRoot();
		$root->getChild('legacyproxylocked/legacyproxylocked.php')->chmod(0000);

		$this->assertFalse($addon->load());
	}

	public function testLoadIncludesTheFile(): void
	{
		$addon = $this->createProxy('legacyproxyload', 'function legacyproxyload_install() {}');

		$this->assertTrue($addon->load());
		$this->assertTrue(function_exists('legacyproxyload_install'));
	}

	public function testLoadThrowsTheErrorOfABrokenFile(): void
	{
		$addon = $this->createProxy('legacyproxybroken', "throw new \\Error('broken');");

		$this->expectException(\Error::class);

		$addon->load();
	}

	public function testInstallAndUninstallCallTheFunctionsOfTheAddon(): void
	{
		$GLOBALS['legacyproxycalls'] = [];

		$addon = $this->createProxy('legacyproxycalls', <<<'PHP'
			function legacyproxycalls_install() { $GLOBALS['legacyproxycalls'][] = 'install'; }
			function legacyproxycalls_uninstall() { $GLOBALS['legacyproxycalls'][] = 'uninstall'; }
			PHP);

		$addon->load();
		$addon->install();
		$addon->uninstall();

		$this->assertSame(['install', 'uninstall'], $GLOBALS['legacyproxycalls']);
		unset($GLOBALS['legacyproxycalls']);
	}

	public function testInstallAndUninstallWithoutFunctionsDoNothing(): void
	{
		$addon = $this->createProxy('legacyproxyempty', '');

		$addon->load();
		$addon->install();
		$addon->uninstall();

		$this->assertFalse($addon->hasAdminSettings());
	}

	public function testAddonWithAnAdminFunctionHasAdminSettings(): void
	{
		$addon = $this->createProxy('legacyproxyadmin', 'function legacyproxyadmin_addon_admin() {}');

		$addon->load();

		$this->assertTrue($addon->hasAdminSettings());
	}
}
