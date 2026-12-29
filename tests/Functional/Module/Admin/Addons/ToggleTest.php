<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Admin\Addons;

use Friendica\BaseModule;
use Friendica\Core\Addon\AddonHelper;
use Friendica\Core\Addon\AddonManagerHelper;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Module\Admin\Addons\Details;
use Friendica\Module\Admin\Addons\Index;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class ToggleTest extends FixtureTestCase
{
	private const UID = 1042; // Local user from api.fixture.php

	private string $workingDir;
	private string $tempDir;

	protected function setUp(): void
	{
		parent::setUp();

		// Create the engine first, it is shared between the tests and its compile directory depends on the working directory
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		Renderer::getTemplateEngine();

		// The details page looks for the addon relative to the working directory
		$this->workingDir = (string) getcwd();
		$this->tempDir    = sys_get_temp_dir() . '/friendica-addons-' . bin2hex(random_bytes(8));
		mkdir($this->tempDir . '/addon', 0777, true);
		chdir($this->tempDir);

		$this->dice = $this->dice->addRule(AddonHelper::class, [
			'instanceOf'      => AddonManagerHelper::class,
			'constructParams' => [$this->tempDir . '/addon'],
		]);
		DI::init($this->dice, true);

		// The user of the fixture has no email address, but the admin is recognized by it
		DI::dba()->update('user', ['email' => 'admin@friendica.local'], ['uid' => self::UID]);
		DI::config()->set('config', 'admin_email', 'admin@friendica.local');

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	protected function tearDown(): void
	{
		$_GET = $_REQUEST = [];
		DI::session()->clear();

		chdir($this->workingDir);
		foreach (glob($this->tempDir . '/addon/*/*.php') ?: [] as $file) {
			unlink($file);
			rmdir(dirname($file));
		}
		rmdir($this->tempDir . '/addon');
		rmdir($this->tempDir);

		parent::tearDown();
	}

	/**
	 * @return array<string, array{class-string<BaseModule>, string, string}>
	 */
	public static function dataModules(): array
	{
		return [
			'list'    => [Index::class, 'admin_addons', 'list'],
			'details' => [Details::class, 'admin_addons_details', 'details'],
		];
	}

	/**
	 * @param class-string<BaseModule> $module
	 */
	#[DataProvider('dataModules')]
	public function testAddonIsDisabled(string $module, string $tokenName, string $suffix): void
	{
		$addon = 'toggleworking' . $suffix;
		$this->installAddon($addon, '');

		$this->toggle($module, $tokenName, $addon);

		self::assertFalse(DI::addonHelper()->isAddonEnabled($addon));
		self::assertSame(["Addon $addon disabled."], DI::sysmsg()->flushInfos());
		self::assertSame([], DI::sysmsg()->flushNotices());
	}

	/**
	 * @param class-string<BaseModule> $module
	 */
	#[DataProvider('dataModules')]
	public function testAddonStaysEnabledAndAdminSeesTheReason(string $module, string $tokenName, string $suffix): void
	{
		$addon = 'togglefailing' . $suffix;
		$this->installAddon($addon, 'throw new \RuntimeException("Still in use");');

		$this->toggle($module, $tokenName, $addon);

		self::assertTrue(DI::addonHelper()->isAddonEnabled($addon));
		self::assertNotNull(DI::config()->get('addons', $addon));
		self::assertSame(["Addon $addon could not be disabled: Still in use"], DI::sysmsg()->flushNotices());
		self::assertSame([], DI::sysmsg()->flushInfos());
	}

	/**
	 * The functions of an addon are global, so every test needs its own addon name
	 */
	private function installAddon(string $addon, string $uninstallBody): void
	{
		mkdir($this->tempDir . '/addon/' . $addon);
		file_put_contents(
			$this->tempDir . "/addon/$addon/$addon.php",
			"<?php\nfunction {$addon}_uninstall(): void { $uninstallBody }\n",
		);

		self::assertTrue(DI::addonHelper()->installAddon($addon));
	}

	/**
	 * @param class-string<BaseModule> $module
	 */
	private function toggle(string $module, string $tokenName, string $addon): void
	{
		$_GET = $_REQUEST = [
			'action' => 'toggle',
			'addon'  => $addon,
			't'      => BaseModule::getFormSecurityToken($tokenName),
		];

		try {
			$this->dice->create($module, [[], ['addon' => $addon]])
				->handleRequest(new ServerRequest('GET', 'https://friendica.local/admin/addons'));
		} catch (FoundException) {
			return;
		}

		self::fail('The page did not redirect');
	}
}
