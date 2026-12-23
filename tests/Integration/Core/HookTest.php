<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Core;

use Friendica\Core\Hook;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

/**
 * How the static Hook class registers, loads and removes hooks
 */
class HookTest extends FixtureTestCase
{
	private const NAME = 'zzhooktest';
	private const FILE = 'addon/zzhooktest/zzhooktest.php';

	protected function tearDown(): void
	{
		DI::dba()->delete('hook', ['hook' => self::NAME]);
		Hook::loadHooks();

		parent::tearDown();
	}

	/** @return array{file: string, function: string, priority: int}[] */
	private function rows(): array
	{
		return DI::dba()->selectToArray('hook', ['file', 'function', 'priority'], ['hook' => self::NAME], ['order' => ['function']]);
	}

	private function rememberRoutes(): void
	{
		DI::cache()->set('routerDispatchData', 'routes');
	}

	private function routesAreRemembered(): bool
	{
		return DI::cache()->get('routerDispatchData') !== null;
	}

	public function testRegisterStoresTheFileRelativeToTheBasePath(): void
	{
		$this->rememberRoutes();

		$this->assertTrue((bool) Hook::register(self::NAME, DI::appHelper()->getBasePath() . '/' . self::FILE, 'first', 5));

		$this->assertEquals([['file' => self::FILE, 'function' => 'first', 'priority' => 5]], $this->rows());
		$this->assertFalse($this->routesAreRemembered());
	}

	public function testRegisterKeepsAnExistingHook(): void
	{
		Hook::register(self::NAME, self::FILE, 'first', 5);
		$this->rememberRoutes();

		$this->assertTrue(Hook::register(self::NAME, self::FILE, 'first', 9));

		$this->assertEquals([['file' => self::FILE, 'function' => 'first', 'priority' => 5]], $this->rows());
		$this->assertTrue($this->routesAreRemembered());
	}

	public function testUnregisterRemovesTheRelativeAndTheAbsoluteFile(): void
	{
		$absolute = DI::appHelper()->getBasePath() . '/' . self::FILE;
		Hook::register(self::NAME, self::FILE, 'first');
		DI::dba()->insert('hook', ['hook' => self::NAME, 'file' => $absolute, 'function' => 'first']);
		$this->rememberRoutes();

		$this->assertTrue(Hook::unregister(self::NAME, $absolute, 'first'));

		$this->assertSame([], $this->rows());
		$this->assertFalse($this->routesAreRemembered());
	}

	public function testLoadHooksOrdersByPriority(): void
	{
		Hook::register(self::NAME, self::FILE, 'a_low', 1);
		Hook::register(self::NAME, self::FILE, 'b_high', 10);

		Hook::loadHooks();

		$this->assertSame([[self::FILE, 'b_high'], [self::FILE, 'a_low']], Hook::getByName(self::NAME));
	}

	public function testDeleteRemovesTheHooksOfTheCondition(): void
	{
		Hook::register(self::NAME, self::FILE, 'first');
		$this->rememberRoutes();

		// called by name, static analysis would report the deprecation
		$delete = 'delete';
		$this->assertTrue(Hook::$delete(['`file` LIKE ?', 'addon/zzhooktest/%']));

		$this->assertSame([], $this->rows());
		$this->assertFalse($this->routesAreRemembered());
	}

	public function testCallingAHookWhoseFunctionIsGoneRemovesIt(): void
	{
		Hook::register(self::NAME, self::FILE, 'zzhooktest_missing');
		Hook::loadHooks();

		Hook::callAll(self::NAME);

		$this->assertSame([], $this->rows());
	}
}
