<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DatabaseException;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Base\Database\Definition\ViewDefinition;
use Friendica\Base\Database\Platform\MySqlPlatform;
use Friendica\Test\Util\Database\RecordingDatabase;
use Friendica\Test\Util\Database\RecordingPdo;
use PHPUnit\Framework\TestCase;

/**
 * Database asks the platform which errors it may repeat
 */
class DatabaseErrorTest extends TestCase
{
	private const DEADLOCK  = ['40001', 1213, 'Deadlock found when trying to get lock'];
	private const DUPLICATE = ['23000', 1062, 'Duplicate entry'];

	private function database(RecordingPdo $connection): Database
	{
		return new RecordingDatabase(
			$this->createStub(IManageConfigValues::class),
			$this->createStub(DbaDefinition::class),
			$this->createStub(ViewDefinition::class),
			new MySqlPlatform(),
			$connection,
		);
	}

	public function testDeadlockIsRepeated(): void
	{
		$connection = new RecordingPdo(false, [['error' => self::DEADLOCK], ['rowCount' => 1]]);
		$database   = $this->database($connection);

		self::assertTrue($database->e('UPDATE `contact` SET `name` = ?', 'a'));
		self::assertCount(2, $connection->statements);
		self::assertSame(0, $database->errorNo());
	}

	public function testOtherErrorIsNotRepeated(): void
	{
		$connection = new RecordingPdo(false, [['error' => self::DUPLICATE], ['rowCount' => 1]]);
		$database   = $this->database($connection);

		self::assertFalse($database->e('INSERT INTO `contact` (`id`) VALUES (?)', 1));
		self::assertCount(1, $connection->statements);
		self::assertSame(1062, $database->errorNo());
	}

	public function testErrorThrowsInTestMode(): void
	{
		$database = $this->database(new RecordingPdo(false, [['error' => self::DUPLICATE]]));
		$database->setTestmode(true);

		$this->expectException(DatabaseException::class);

		$database->e('INSERT INTO `contact` (`id`) VALUES (?)', 1);
	}
}
