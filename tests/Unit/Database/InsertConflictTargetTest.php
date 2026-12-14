<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Database\Database;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Database\Definition\ViewDefinition;
use Friendica\Test\Util\Database\RecordingDatabase;
use Friendica\Test\Util\Database\RecordingPdo;
use Friendica\Test\Util\Database\RecordingPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class InsertConflictTargetTest extends TestCase
{
	private const TABLES = [
		'config' => ['indexes' => [
			'PRIMARY' => ['id'],
			'cat_k'   => ['UNIQUE', 'cat', 'k'],
		]],
		'post-media' => ['indexes' => [
			'PRIMARY'    => ['id'],
			'uri-id-url' => ['UNIQUE', 'uri-id', 'url(512)'],
			'uri-id-id'  => ['uri-id', 'id'],
		]],
		'post-counts' => ['indexes' => [
			'PRIMARY' => ['uri-id', 'vid', 'reaction', 'parent-uri-id'],
			'vid'     => ['vid'],
		]],
	];

	private RecordingPlatform $platform;

	private function database(bool $testmode): Database
	{
		$dbaDefinition = $this->createStub(DbaDefinition::class);
		$dbaDefinition->method('getAll')->willReturn(self::TABLES);

		$this->platform = new RecordingPlatform();

		$database = new RecordingDatabase(
			$this->createStub(IManageConfigValues::class),
			$dbaDefinition,
			$this->createStub(ViewDefinition::class),
			$this->platform,
			new RecordingPdo(),
		);
		$database->setTestmode($testmode);

		return $database;
	}

	public static function dataTargets(): array
	{
		return [
			'only key'                         => ['post-counts', [], ['uri-id', 'vid', 'reaction', 'parent-uri-id']],
			'unique key'                       => ['config', ['cat', 'k'], ['cat', 'k']],
			'unique key in other order'        => ['config', ['k', 'cat'], ['cat', 'k']],
			'primary key next to a unique key' => ['config', ['id'], ['id']],
			'prefix length'                    => ['post-media', ['uri-id', 'url'], ['uri-id', 'url(512)']],
			'table outside the definition'     => ['friendica.config', ['cat', 'k'], ['cat', 'k']],
		];
	}

	/**
	 * @param string[] $fields
	 * @param string[] $expected
	 */
	#[DataProvider('dataTargets')]
	public function testInsertUpdatePassesTheUniqueKey(string $table, array $fields, array $expected): void
	{
		$this->database(true)->insert($table, ['v' => 'x'], Database::INSERT_UPDATE, $fields);

		self::assertSame([$expected], $this->platform->targets);
	}

	public static function dataRejected(): array
	{
		return [
			'missing fields' => ['config', []],
			'no unique key'  => ['config', ['cat']],
			'normal index'   => ['post-media', ['uri-id', 'id']],
		];
	}

	/**
	 * @param string[] $fields
	 */
	#[DataProvider('dataRejected')]
	public function testInsertUpdateRejectsAmbiguousFieldsInTestMode(string $table, array $fields): void
	{
		$this->expectException(\InvalidArgumentException::class);

		$this->database(true)->insert($table, ['v' => 'x'], Database::INSERT_UPDATE, $fields);
	}

	public function testInsertUpdateStillInsertsWithMissingFieldsOutsideTestMode(): void
	{
		self::assertTrue($this->database(false)->insert('config', ['v' => 'x'], Database::INSERT_UPDATE));
		self::assertSame([[]], $this->platform->targets);
	}

	public function testInsertUpdateStillInsertsWithWrongFieldsOutsideTestMode(): void
	{
		self::assertTrue($this->database(false)->insert('config', ['v' => 'x'], Database::INSERT_UPDATE, ['cat']));
		self::assertSame([['cat']], $this->platform->targets);
	}

	public function testOtherModesPassNoTarget(): void
	{
		$database = $this->database(true);
		$database->insert('config', ['v' => 'x']);
		$database->insert('config', ['v' => 'x'], Database::INSERT_IGNORE);

		self::assertSame([[], []], $this->platform->targets);
	}
}
