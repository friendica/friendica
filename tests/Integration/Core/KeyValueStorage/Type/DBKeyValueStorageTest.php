<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Core\KeyValueStorage\Type;

use Friendica\Core\KeyValueStorage\Capability\IManageKeyValuePairs;
use Friendica\Core\KeyValueStorage\Type\DBKeyValueStorage;
use Friendica\Database\Database;
use Friendica\Test\Util\CreateDatabaseTrait;
use PHPUnit\Framework\TestCase;

class DBKeyValueStorageTest extends TestCase
{
	use CreateDatabaseTrait;

	/** @var Database */
	protected $database;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setUpVfsDir();
		$this->setUpDb();
	}

	protected function tearDown(): void
	{
		parent::tearDown();

		$this->tearDownDb();
	}

	public function getInstance(): IManageKeyValuePairs
	{
		$this->database = $this->getDbInstance();

		return new DBKeyValueStorage($this->database);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testUpdatedAt($k, $v): void
	{
		$instance = $this->getInstance();

		$instance->set($k, $v);

		self::assertEquals($v, $instance->get($k));
		self::assertEquals($v, $instance[$k]);

		$entry = $this->database->selectFirst(DBKeyValueStorage::DB_KEY_VALUE_TABLE, ['updated_at'], ['k' => $k]);
		self::assertNotEmpty($entry);

		$updateAt = $entry['updated_at'];

		$instance->set($k, 'another_value');

		self::assertEquals('another_value', $instance->get($k));
		self::assertEquals('another_value', $instance[$k]);

		$entry = $this->database->selectFirst(DBKeyValueStorage::DB_KEY_VALUE_TABLE, ['updated_at'], ['k' => $k]);
		self::assertNotEmpty($entry);

		$updateAtAfter = $entry['updated_at'];

		self::assertGreaterThanOrEqual($updateAt, $updateAtAfter);
	}

	public function testInstance(): void
	{
		$instance = $this->getInstance();

		self::assertInstanceOf(IManageKeyValuePairs::class, $instance); // @phpstan-ignore staticMethod.alreadyNarrowedType
	}

	public static function dataTests(): array
	{
		return [
			'string'       => ['k' => 'data', 'v' => 'it'],
			'boolTrue'     => ['k' => 'data', 'v' => true],
			'boolFalse'    => ['k' => 'data', 'v' => false],
			'integer'      => ['k' => 'data', 'v' => 235],
			'decimal'      => ['k' => 'data', 'v' => 2.456],
			'array'        => ['k' => 'data', 'v' => ['1', 2, '3', true, false]],
			'boolIntTrue'  => ['k' => 'data', 'v' => 1],
			'boolIntFalse' => ['k' => 'data', 'v' => 0],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testGetSetDelete($k, $v): void
	{
		$instance = $this->getInstance();

		$instance->set($k, $v);

		self::assertEquals($v, $instance->get($k));
		self::assertEquals($v, $instance[$k]);

		$instance->delete($k);

		self::assertNull($instance->get($k));
		self::assertNull($instance[$k]);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testSetOverride($k, $v): void
	{
		$instance = $this->getInstance();

		$instance->set($k, $v);

		self::assertEquals($v, $instance->get($k));
		self::assertEquals($v, $instance[$k]);

		$instance->set($k, 'another_value');

		self::assertEquals('another_value', $instance->get($k));
		self::assertEquals('another_value', $instance[$k]);
	}

	public function testIncrementMissingKey(): void
	{
		$instance = $this->getInstance();

		$instance->increment('counter');

		self::assertEquals(1, $instance->get('counter'));

		$entry = $this->database->selectFirst(DBKeyValueStorage::DB_KEY_VALUE_TABLE, ['updated_at'], ['k' => 'counter']);
		self::assertNotEmpty($entry['updated_at']);
	}

	public function testIncrementExistingValue(): void
	{
		$instance = $this->getInstance();

		$instance->set('counter', 41);
		$instance->increment('counter');
		$instance->increment('counter');

		self::assertEquals(43, $instance->get('counter'));
	}

	public function testIncrementNonNumericValue(): void
	{
		$instance = $this->getInstance();

		$instance->set('counter', 'it');
		$instance->increment('counter');

		self::assertEquals(1, $instance->get('counter'));
	}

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

	#[\PHPUnit\Framework\Attributes\DataProvider('dataTests')]
	public function testOffsetSetDelete($k, $v): void
	{
		$instance = $this->getInstance();

		$instance[$k] = $v;

		self::assertEquals($v, $instance->get($k));
		self::assertEquals($v, $instance[$k]);

		unset($instance[$k]);

		self::assertNull($instance->get($k));
		self::assertNull($instance[$k]);
	}
}
