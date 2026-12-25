<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Database;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Base\Database\Definition\ViewDefinition;
use Friendica\Base\Database\Platform\MySqlPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Both drivers report the error of a failed statement
 */
final class DatabaseErrorTest extends TestCase
{
	private const ERROR_NO_SUCH_TABLE = 1146;
	private const ERROR_DUPLICATE     = 1062;

	private function database(bool $mysqli): Database
	{
		// $_SERVER like StaticDatabase: other tests unset the environment variables
		$settings = [
			'hostname'    => $_SERVER['MYSQL_HOST']     ?? '',
			'port'        => $_SERVER['MYSQL_PORT']     ?? '',
			'username'    => $_SERVER['MYSQL_USERNAME'] ?? ($_SERVER['MYSQL_USER'] ?? ''),
			'password'    => $_SERVER['MYSQL_PASSWORD'] ?? '',
			'database'    => $_SERVER['MYSQL_DATABASE'] ?? '',
			'charset'     => 'utf8mb4',
			'disable_pdo' => $mysqli,
		];

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(fn (string $cat, string $key): string|bool|null => ($cat === 'database') ? ($settings[$key] ?? null) : null);

		$database = new Database($config, $this->createStub(DbaDefinition::class), $this->createStub(ViewDefinition::class), new MySqlPlatform());
		self::assertTrue($database->isConnected(), 'No connection with the MYSQL_* settings');

		return $database;
	}

	/**
	 * @return array<string, array{bool}>
	 */
	public static function dataDrivers(): array
	{
		return [
			'pdo'    => [false],
			'mysqli' => [true],
		];
	}

	#[DataProvider('dataDrivers')]
	public function testStatementWithoutParameters(bool $mysqli): void
	{
		$database = $this->database($mysqli);

		self::assertFalse($database->e('DELETE FROM `no-such-table`'));
		self::assertSame(self::ERROR_NO_SUCH_TABLE, $database->errorNo());
	}

	#[DataProvider('dataDrivers')]
	public function testStatementThatCannotBePrepared(bool $mysqli): void
	{
		$database = $this->database($mysqli);

		self::assertFalse($database->e('DELETE FROM `no-such-table` WHERE `id` = ?', 1));
		self::assertSame(self::ERROR_NO_SUCH_TABLE, $database->errorNo());
	}

	#[DataProvider('dataDrivers')]
	public function testStatementThatFailsOnExecution(bool $mysqli): void
	{
		$database = $this->database($mysqli);
		$database->e('CREATE TEMPORARY TABLE `error-test` (`id` INT PRIMARY KEY)');

		self::assertTrue($database->e('INSERT INTO `error-test` (`id`) VALUES (?)', 1));
		self::assertFalse($database->e('INSERT INTO `error-test` (`id`) VALUES (?)', 1));
		self::assertSame(self::ERROR_DUPLICATE, $database->errorNo());
	}

	#[DataProvider('dataDrivers')]
	public function testQueryKeepsTheError(bool $mysqli): void
	{
		$database = $this->database($mysqli);

		self::assertFalse($database->p('SELECT * FROM `no-such-table`'));
		self::assertSame(self::ERROR_NO_SUCH_TABLE, $database->errorNo());
	}
}
