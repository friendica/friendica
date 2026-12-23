<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Hooks;

use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Hooks\HookRegistry;
use Friendica\Core\Hooks\Repository\Hook;
use Friendica\Database\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The registry drops the cached routes whenever the hooks change, addons can provide routes
 */
class HookRegistryTest extends TestCase
{
	private function registry(Database $database, ICanCache $cache): HookRegistry
	{
		return new HookRegistry(new Hook($database), $cache);
	}

	private function cacheExpectingToBeCleared(bool $cleared): ICanCache
	{
		$cache = $this->createMock(ICanCache::class);
		$cache->expects($cleared ? $this->once() : $this->never())->method('delete')->with('routerDispatchData');

		return $cache;
	}

	public function testAllReturnsTheRows(): void
	{
		$rows     = [['hook' => 'page_end', 'file' => 'addon/a/a.php', 'function' => 'a_page_end']];
		$database = $this->createStub(Database::class);
		$database->method('selectToArray')->willReturn($rows);

		$this->assertSame($rows, $this->registry($database, $this->createStub(ICanCache::class))->all());
	}

	public function testRegisterInsertsANewHookAndClearsTheRoutes(): void
	{
		$database = $this->createMock(Database::class);
		$database->method('exists')->willReturn(false);
		$database->expects($this->once())
			->method('insert')
			->with('hook', ['hook' => 'page_end', 'file' => 'addon/a/a.php', 'function' => 'a_page_end', 'priority' => 3])
			->willReturn(true);

		$this->assertTrue($this->registry($database, $this->cacheExpectingToBeCleared(true))->register('page_end', 'addon/a/a.php', 'a_page_end', 3));
	}

	public function testRegisterKeepsAnExistingHook(): void
	{
		$database = $this->createMock(Database::class);
		$database->method('exists')->willReturn(true);
		$database->expects($this->never())->method('insert');

		$this->assertTrue($this->registry($database, $this->cacheExpectingToBeCleared(false))->register('page_end', 'addon/a/a.php', 'a_page_end'));
	}

	public function testAFailedInsertKeepsTheRoutes(): void
	{
		$database = $this->createStub(Database::class);
		$database->method('insert')->willReturn(false);

		$this->assertFalse($this->registry($database, $this->cacheExpectingToBeCleared(false))->register('page_end', 'addon/a/a.php', 'a_page_end'));
	}

	/** @return array<string, array{0: string, 1: list<string>, 2: array<int|string, mixed>}> */
	public static function dataDelete(): array
	{
		return [
			'one hook'      => ['unregister', ['page_end', 'addon/a/a.php', 'a_page_end'], ['hook' => 'page_end', 'file' => 'addon/a/a.php', 'function' => 'a_page_end']],
			'a file'        => ['deleteByFile', ['view/theme/a/theme.php'], ['file' => 'view/theme/a/theme.php']],
			'a theme'       => ['deleteByThemeFolder', ['frio'], ['`file` LIKE ?', 'view/theme/frio/%']],
			'an addon'      => ['deleteByAddon', ['helloaddon'], ['`file` LIKE ?', '%/helloaddon/helloaddon.php']],
			'any condition' => ['delete', [['hook' => 'page_end']], ['hook' => 'page_end']],
		];
	}

	/**
	 * @param list<mixed>              $arguments
	 * @param array<int|string, mixed> $condition
	 */
	#[DataProvider('dataDelete')]
	public function testDeletingHooksClearsTheRoutes(string $method, array $arguments, array $condition): void
	{
		$database = $this->createMock(Database::class);
		$database->expects($this->once())->method('delete')->with('hook', $condition)->willReturn(true);

		$this->assertTrue($this->registry($database, $this->cacheExpectingToBeCleared(true))->$method(...$arguments));
	}

	public function testAFailedDeleteKeepsTheRoutes(): void
	{
		$database = $this->createStub(Database::class);
		$database->method('delete')->willReturn(false);

		$this->assertFalse($this->registry($database, $this->cacheExpectingToBeCleared(false))->deleteByAddon('helloaddon'));
	}
}
