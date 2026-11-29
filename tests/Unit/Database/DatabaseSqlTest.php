<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Database\Definition\DbaDefinition;
use Friendica\Database\Definition\ViewDefinition;
use Friendica\Test\Util\Database\RecordingDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the SQL that the MySQL code path generates today.
 *
 * Moving dialect code into a platform class must not change any of these statements.
 */
class DatabaseSqlTest extends TestCase
{
	private function database(): RecordingDatabase
	{
		$connection = $this->createStub(PDO::class);
		$connection->method('getAttribute')->willReturn(false);
		$connection->method('inTransaction')->willReturn(false);
		$connection->method('quote')->willReturnCallback(fn (string $value): string => "'" . addslashes($value) . "'");

		return new RecordingDatabase(
			$this->createStub(IManageConfigValues::class),
			$this->createStub(DbaDefinition::class),
			$this->createStub(ViewDefinition::class),
			$connection,
		);
	}

	public static function dataStatements(): array
	{
		return [
			'insert' => [
				fn (Database $db): bool => $db->insert('contact', ['uid' => 1, 'name' => 'a']),
				[['INSERT INTO `contact` (`uid`, `name`) VALUES (?, ?)', [1, 'a']]],
			],
			'insert with schema' => [
				fn (Database $db): bool => $db->insert('friendica.contact', ['uid' => 1]),
				[['INSERT INTO `friendica`.`contact` (`uid`) VALUES (?)', [1]]],
			],
			'insert ignore' => [
				fn (Database $db): bool => $db->insert('contact', ['uid' => 1, 'name' => 'a'], Database::INSERT_IGNORE),
				[['INSERT IGNORE INTO `contact` (`uid`, `name`) VALUES (?, ?)', [1, 'a']]],
			],
			'insert update' => [
				fn (Database $db): bool => $db->insert('contact', ['uid' => 1, 'name' => 'a'], Database::INSERT_UPDATE),
				[['INSERT INTO `contact` (`uid`, `name`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `uid` = ?, `name` = ?', [1, 'a', 1, 'a']]],
			],
			'batch insert' => [
				fn (Database $db): bool => $db->batchInsert('tag', [['name' => 'a', 'type' => 1], ['name' => 'b']]),
				[['INSERT INTO `tag` (`name`, `type`) VALUES (?, ?), (?, ?)', ['a', 1, 'b', null]]],
			],
			'batch insert ignore' => [
				fn (Database $db): bool => $db->batchInsert('tag', [['name' => 'a']], Database::INSERT_IGNORE),
				[['INSERT IGNORE INTO `tag` (`name`) VALUES (?)', ['a']]],
			],
			'batch insert ignores the update mode' => [
				fn (Database $db): bool => $db->batchInsert('tag', [['name' => 'a']], Database::INSERT_UPDATE),
				[['INSERT INTO `tag` (`name`) VALUES (?)', ['a']]],
			],
			'replace' => [
				fn (Database $db): bool => $db->replace('pconfig', ['uid' => 1, 'k' => 'x']),
				[['REPLACE `pconfig` (`uid`, `k`) VALUES (?, ?)', [1, 'x']]],
			],
			'update' => [
				fn (Database $db) => $db->update('contact', ['name' => 'a'], ['id' => 5]),
				[['UPDATE `contact` SET `name` = ? WHERE (`id` = ?)', ['a', 5]]],
			],
			'update with direct field' => [
				fn (Database $db) => $db->update('contact', ['name' => 'a', '`count` = `count` + 1'], ['id' => 5]),
				[['UPDATE `contact` SET `name` = ? , `count` = `count` + 1 WHERE (`id` = ?)', ['a', 5]]],
			],
			'update with condition string' => [
				fn (Database $db): bool => $db->update('contact', ['name' => 'a'], ['`id` > ? AND `uid` = ?', 5, 1]),
				[['UPDATE `contact` SET `name` = ? WHERE (`id` > ? AND `uid` = ?)', ['a', 5, 1]]],
			],
			'update ignore' => [
				fn (Database $db) => $db->update('contact', ['name' => 'a'], ['id' => 5], [], ['ignore' => true]),
				[['UPDATE IGNORE `contact` SET `name` = ? WHERE (`id` = ?)', ['a', 5]]],
			],
			'update skips unchanged old fields' => [
				fn (Database $db) => $db->update('contact', ['name' => 'a', 'nick' => 'b'], ['id' => 5], ['name' => 'a', 'nick' => 'c']),
				[['UPDATE `contact` SET `nick` = ? WHERE (`id` = ?)', ['b', 5]]],
			],
			'update on duplicate' => [
				fn (Database $db) => $db->update('pconfig', ['v' => 'x'], ['uid' => 1, 'k' => 'y'], true),
				[
					['SELECT * FROM `pconfig` WHERE (`uid` = ? AND `k` = ?) LIMIT 1', [1, 'y']],
					['REPLACE `pconfig` (`uid`, `k`, `v`) VALUES (?, ?, ?)', [1, 'y', 'x']],
				],
			],
			'delete' => [
				fn (Database $db): bool => $db->delete('contact', ['id' => 5]),
				[['DELETE FROM `contact`  WHERE (`id` = ?)', [5]]],
			],
			'delete with condition string' => [
				fn (Database $db): bool => $db->delete('contact', ['`id` > ? AND `uid` = ?', 5, 1]),
				[['DELETE FROM `contact`  WHERE (`id` > ? AND `uid` = ?)', [5, 1]]],
			],
			'select' => [
				fn (Database $db) => $db->select('contact', ['id', 'name'], ['uid' => 1, 'network' => ['dfrn', 'apub'], 'deleted' => null]),
				[['SELECT `id`, `name` FROM `contact` WHERE (`uid` = ? AND `network` IN (?, ?) AND `deleted` IS NULL)', [1, 'dfrn', 'apub']]],
			],
			'select with schema' => [
				fn (Database $db) => $db->select('friendica.contact', ['id'], ['id' => 5]),
				[['SELECT `id` FROM `friendica`.`contact` WHERE (`id` = ?)', [5]]],
			],
			'select with empty IN' => [
				fn (Database $db) => $db->select('contact', [], ['id' => []]),
				[['SELECT * FROM `contact` WHERE (FALSE)', []]],
			],
			'select with mixed IN types' => [
				fn (Database $db) => $db->select('contact', [], ['id' => [1, 'a']]),
				[['SELECT * FROM `contact` WHERE (`id` IN (?, ?))', ['1', 'a']]],
			],
			'select without condition' => [
				fn (Database $db) => $db->select('contact'),
				[['SELECT * FROM `contact` WHERE (1)', []]],
			],
			'select with order and limit' => [
				fn (Database $db) => $db->select('contact', ['id'], [], ['order' => ['id', 'name' => true, 'created' => 'ASC', 'updated' => false], 'limit' => 10]),
				[['SELECT `id` FROM `contact` WHERE (1) ORDER BY `id`, `name` DESC, `created` ASC, `updated` ASC LIMIT 10', []]],
			],
			'select with offset' => [
				fn (Database $db) => $db->select('contact', ['id'], [], ['limit' => [20, 10]]),
				[['SELECT `id` FROM `contact` WHERE (1) LIMIT 20, 10', []]],
			],
			'select random' => [
				fn (Database $db) => $db->select('contact', ['id'], [], ['order' => ['RAND()'], 'limit' => 1]),
				[['SELECT `id` FROM `contact` WHERE (1) ORDER BY RAND() LIMIT 1', []]],
			],
			'select with group by' => [
				fn (Database $db) => $db->select('post', ['uri-id', 'uid'], [], ['group_by' => ['uri-id'], 'order' => ['received' => true]]),
				[['SELECT `uri-id`, MIN(`uid`) AS `uid`, MIN(`received`) AS `received` FROM `post` WHERE (1) GROUP BY `uri-id` ORDER BY `received` DESC', []]],
			],
			'select first' => [
				fn (Database $db) => $db->selectFirst('contact', ['id'], ['id' => 5]),
				[['SELECT `id` FROM `contact` WHERE (`id` = ?) LIMIT 1', [5]]],
			],
			'exists' => [
				fn (Database $db): bool => $db->exists('contact', ['id' => 5]),
				[['SELECT `id` FROM `contact` WHERE (`id` = ?) LIMIT 1', [5]]],
			],
			'count' => [
				fn (Database $db): int => $db->count('contact', ['uid' => 1]),
				[['SELECT COUNT(*) AS `count` FROM `contact` WHERE (`uid` = ?)', [1]]],
			],
			'count expression' => [
				fn (Database $db): int => $db->count('contact', [], ['expression' => 'uid']),
				[['SELECT COUNT(`uid`) AS `count` FROM `contact` WHERE (1)', []]],
			],
			'count distinct' => [
				fn (Database $db): int => $db->count('contact', [], ['expression' => 'uid', 'distinct' => true]),
				[['SELECT COUNT(DISTINCT `uid`) AS `count` FROM `contact` WHERE (1)', []]],
			],
			'replace in table fields' => [
				fn (Database $db) => $db->replaceInTableFields('contact', ['url', 'photo'], "http://a'", 'https://b'),
				[["UPDATE `contact` SET `url` = REPLACE(`url`, 'http://a\\'', 'https://b'), `photo` = REPLACE(`photo`, 'http://a\\'', 'https://b');", []]],
			],
			'lock' => [
				fn (Database $db): bool => $db->lock('workerqueue'),
				[['SET autocommit=0', []], ['LOCK TABLES `workerqueue` WRITE', []]],
			],
			'unlock' => [
				fn (Database $db): bool => $db->unlock(),
				[['UNLOCK TABLES', []], ['SET autocommit=1', []]],
			],
		];
	}

	#[DataProvider('dataStatements')]
	public function testStatements(\Closure $call, array $expected): void
	{
		$db = $this->database();

		$call($db);

		self::assertSame($expected, $db->statements);
	}

	public function testQuoteIdentifierEscapesBackticks(): void
	{
		self::assertSame('`schema`.`ta``ble`', DBA::quoteIdentifier('schema.ta`ble'));
	}

	public function testMergeConditions(): void
	{
		self::assertSame(
			['`uid` = ? AND `network` IN (?, ?) AND (`id` > ?)', 1, 'dfrn', 'apub', 5],
			DBA::mergeConditions(['uid' => 1, 'network' => ['dfrn', 'apub']], ['(`id` > ?)', 5]),
		);
	}
}
