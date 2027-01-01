<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\KeyValueStorage\Type;

use Friendica\Core\KeyValueStorage\Type\DBKeyValueStorage;
use Friendica\Database\Database;
use PHPUnit\Framework\TestCase;

class DBKeyValueStorageTest extends TestCase
{
	public function testIncrementKeyCreatedConcurrently(): void
	{
		$calls = [];

		// Without return value generation a call that the test does not expect fails it
		$database = $this->getMockBuilder(Database::class)
			->disableOriginalConstructor()
			->disableAutoReturnValueGeneration()
			->getMock();
		$database->method('update')->with(DBKeyValueStorage::DB_KEY_VALUE_TABLE, self::isArray(), ['k' => 'counter'], [], [])->willReturnCallback(function () use (&$calls): bool {
			$calls[] = 'update';
			return true;
		});
		$database->expects(self::exactly(2))->method('affectedRows')->willReturnOnConsecutiveCalls(0, 1);
		// The insert is ignored, because another process created the key after the first update
		$database->method('insert')->with(DBKeyValueStorage::DB_KEY_VALUE_TABLE, self::isArray(), Database::INSERT_IGNORE)->willReturnCallback(function () use (&$calls): bool {
			$calls[] = 'insert';
			return false;
		});

		$instance = new DBKeyValueStorage($database);
		$instance->increment('counter');

		self::assertSame(['update', 'insert', 'update'], $calls);
	}
}
