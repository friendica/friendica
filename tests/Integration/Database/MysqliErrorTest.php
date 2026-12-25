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
use PHPUnit\Framework\TestCase;

/**
 * Failed statements on mysqli return false with the error number instead of throwing
 */
final class MysqliErrorTest extends TestCase
{
	private const ERROR_NO_SUCH_TABLE = 1146;
	private const ERROR_DUPLICATE     = 1062;

	private function database(): Database
	{
		// $_SERVER like StaticDatabase: other tests unset the environment variables
		$settings = [
			'hostname'    => $_SERVER['MYSQL_HOST']     ?? '',
			'port'        => $_SERVER['MYSQL_PORT']     ?? '',
			'username'    => $_SERVER['MYSQL_USERNAME'] ?? ($_SERVER['MYSQL_USER'] ?? ''),
			'password'    => $_SERVER['MYSQL_PASSWORD'] ?? '',
			'database'    => $_SERVER['MYSQL_DATABASE'] ?? '',
			'charset'     => 'utf8mb4',
			'disable_pdo' => true,
		];

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(fn (string $cat, string $key): string|bool|null => ($cat === 'database') ? ($settings[$key] ?? null) : null);

		$database = new Database($config, $this->createStub(DbaDefinition::class), $this->createStub(ViewDefinition::class), new MySqlPlatform());
		self::assertTrue($database->isConnected(), 'No connection with the MYSQL_* settings');
		self::assertSame(Database::MYSQLI, $database->getDriver());

		return $database;
	}

	public function testStatementWithoutParameters(): void
	{
		$database = $this->database();

		self::assertFalse($database->e('DELETE FROM `no-such-table`'));
		self::assertSame(self::ERROR_NO_SUCH_TABLE, $database->errorNo());
	}

	public function testStatementThatCannotBePrepared(): void
	{
		$database = $this->database();

		self::assertFalse($database->e('DELETE FROM `no-such-table` WHERE `id` = ?', 1));
		self::assertSame(self::ERROR_NO_SUCH_TABLE, $database->errorNo());
	}

	public function testStatementThatFailsOnExecution(): void
	{
		$database = $this->database();
		$database->e('CREATE TEMPORARY TABLE `mysqli-error-test` (`id` INT PRIMARY KEY)');

		self::assertTrue($database->e('INSERT INTO `mysqli-error-test` (`id`) VALUES (?)', 1));
		self::assertFalse($database->e('INSERT INTO `mysqli-error-test` (`id`) VALUES (?)', 1));
		self::assertSame(self::ERROR_DUPLICATE, $database->errorNo());
	}
}
