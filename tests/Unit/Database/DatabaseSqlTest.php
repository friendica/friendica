<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Base\Database\Definition\ViewDefinition;
use Friendica\Base\Database\Platform\MySqlPlatform;
use Friendica\Test\Util\Database\RecordingDatabase;
use Friendica\Test\Util\Database\RecordingPdo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the SQL that the MySQL code path generates today.
 *
 * Moving dialect code into a platform class must not change any of these statements.
 */
class DatabaseSqlTest extends TestCase
{
	/**
	 * @param array<string, array{fields: array<string, array{type: string}>}> $tables
	 */
	private function database(RecordingPdo $connection, array $tables = []): RecordingDatabase
	{
		$dbaDefinition = $this->createStub(DbaDefinition::class);
		$dbaDefinition->method('getAll')->willReturn($tables);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(fn (string $cat, string $key): ?string => ($cat === 'database' && $key === 'database') ? 'friendica' : null);

		return new RecordingDatabase(
			$config,
			$dbaDefinition,
			$this->createStub(ViewDefinition::class),
			new MySqlPlatform(),
			$connection,
		);
	}

	/**
	 * @return array<string, mixed> A row of SHOW PROCESSLIST
	 */
	private static function process(int $id, ?string $database, string $command, int $seconds, string $state = '', ?string $query = null): array
	{
		return ['Id' => (string) $id, 'User' => 'friendica', 'Host' => 'localhost', 'db' => $database, 'Command' => $command, 'Time' => (string) $seconds, 'State' => $state, 'Info' => $query];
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
			'insert casts booleans' => [
				fn (Database $db): bool => $db->insert('contact', ['blocked' => true, 'pending' => false]),
				[['INSERT INTO `contact` (`blocked`, `pending`) VALUES (?, ?)', [1, 0]]],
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
			'update on duplicate with existing row' => [
				fn (Database $db) => $db->update('pconfig', ['v' => 'x'], ['uid' => 1, 'k' => 'y'], true),
				[
					['SELECT * FROM `pconfig` WHERE (`uid` = ? AND `k` = ?) LIMIT 1', [1, 'y']],
					['UPDATE `pconfig` SET `v` = ? WHERE (`uid` = ? AND `k` = ?)', ['x', 1, 'y']],
				],
				[['rows' => [['uid' => 1, 'k' => 'y', 'v' => 'z']]]],
			],
			'delete' => [
				fn (Database $db): bool => $db->delete('contact', ['id' => 5]),
				[['DELETE FROM `contact` WHERE (`id` = ?)', [5]]],
			],
			'delete with condition string' => [
				fn (Database $db): bool => $db->delete('contact', ['`id` > ? AND `uid` = ?', 5, 1]),
				[['DELETE FROM `contact` WHERE (`id` > ? AND `uid` = ?)', [5, 1]]],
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
			'processes' => [
				fn (Database $db): array => $db->processes(),
				[['SHOW PROCESSLIST', []]],
			],
			'variable' => [
				fn (Database $db) => $db->getVariable('max_connections'),
				[['SHOW GLOBAL VARIABLES WHERE `Variable_name` = ?', ['max_connections']]],
			],
			'status' => [
				fn (Database $db): ?string => $db->getStatus('Threads_connected'),
				[['SHOW GLOBAL STATUS WHERE `Variable_name` = ?', ['Threads_connected']]],
			],
			'max user connections' => [
				fn (Database $db): int => $db->maxUserConnections(),
				[
					['SHOW VARIABLES WHERE `Variable_name` = ?', ['max_user_connections']],
					['SHOW GRANTS', []],
				],
			],
			'delete sleeping processes' => [
				fn (Database $db) => $db->deleteSleepingProcesses(),
				[
					['SELECT DATABASE() AS `db`', []],
					['SHOW PROCESSLIST', []],
					['KILL ?', [7]],
				],
				[
					['rows' => [['db' => 'friendica']]],
					['rows' => [
						self::process(7, 'friendica', 'Sleep', 300),
						self::process(8, 'friendica', 'Sleep', 299),
						self::process(9, 'other', 'Sleep', 300),
						self::process(10, 'friendica', 'Query', 300),
						self::process(11, null, 'Sleep', 300),
					]],
				],
			],
		];
	}

	/**
	 * @param array{rows?: array<string, mixed>[], rowCount?: int}[] $results
	 */
	#[DataProvider('dataStatements')]
	public function testStatements(\Closure $call, array $expected, array $results = []): void
	{
		$connection = new RecordingPdo(false, $results);

		$call($this->database($connection));

		self::assertSame($expected, $connection->statements);
	}

	public static function dataReturnValues(): array
	{
		return [
			'insert ignore inserted' => [
				fn (Database $db): bool => $db->insert('contact', ['uid' => 1], Database::INSERT_IGNORE),
				[['rowCount' => 1]],
				true,
			],
			'insert ignore skipped' => [
				fn (Database $db): bool => $db->insert('contact', ['uid' => 1], Database::INSERT_IGNORE),
				[['rowCount' => 0]],
				false,
			],
			'insert' => [
				fn (Database $db): bool => $db->insert('contact', ['uid' => 1]),
				[['rowCount' => 0]],
				true,
			],
			'exists with row' => [
				fn (Database $db): bool => $db->exists('contact', ['id' => 5]),
				[['rows' => [['id' => 5]]]],
				true,
			],
			'exists without row' => [
				fn (Database $db): bool => $db->exists('contact', ['id' => 5]),
				[],
				false,
			],
			'count' => [
				fn (Database $db): int => $db->count('contact', ['uid' => 1]),
				[['rows' => [['count' => '3']]]],
				3,
			],
			'count without row' => [
				fn (Database $db): int => $db->count('contact', ['uid' => 1]),
				[],
				0,
			],
			'select first with row' => [
				fn (Database $db) => $db->selectFirst('contact', ['id'], ['id' => 5]),
				[['rows' => [['id' => '5']]]],
				['id' => '5'],
			],
			'select first without row' => [
				fn (Database $db) => $db->selectFirst('contact', ['id'], ['id' => 5]),
				[],
				false,
			],
			'processes' => [
				fn (Database $db): array => array_map(get_object_vars(...), $db->processes()),
				[['rows' => [
					self::process(7, 'friendica', 'Query', 3, ' Sending data ', 'SELECT 1'),
					['Id' => '8', 'User' => 'friendica', 'Host' => 'localhost', 'db' => null, 'Command' => 'Sleep', 'Time' => '0', 'State' => null, 'Info' => null],
				]]],
				[
					['id' => 7, 'database' => 'friendica', 'sleeping' => false, 'seconds' => 3, 'state' => 'Sending data', 'query' => 'SELECT 1'],
					['id' => 8, 'database' => null, 'sleeping' => true, 'seconds' => 0, 'state' => '', 'query' => ''],
				],
			],
			'variable' => [
				fn (Database $db) => $db->getVariable('max_connections'),
				[['rows' => [['Variable_name' => 'max_connections', 'Value' => '151']]]],
				'151',
			],
			'variable without row' => [
				fn (Database $db) => $db->getVariable('unknown'),
				[],
				null,
			],
			'status' => [
				fn (Database $db): ?string => $db->getStatus('Threads_connected'),
				[['rows' => [['Variable_name' => 'Threads_connected', 'Value' => '12']]]],
				'12',
			],
			'status without row' => [
				fn (Database $db): ?string => $db->getStatus('unknown'),
				[],
				null,
			],
			'max user connections from the server setting' => [
				fn (Database $db): int => $db->maxUserConnections(),
				[
					['rows' => [['Variable_name' => 'max_user_connections', 'Value' => '20']]],
					['rows' => [['Grants for friendica@%' => 'GRANT ALL PRIVILEGES ON `friendica`.* TO `friendica`@`%`']]],
				],
				20,
			],
			'max user connections from a grant' => [
				fn (Database $db): int => $db->maxUserConnections(),
				[
					['rows' => [['Variable_name' => 'max_user_connections', 'Value' => '20']]],
					['rows' => [
						['Grants for friendica@%' => 'GRANT USAGE ON *.* TO `friendica`@`%` WITH MAX_USER_CONNECTIONS 5'],
						['Grants for friendica@%' => 'GRANT ALL PRIVILEGES ON `friendica`.* TO `friendica`@`%`'],
					]],
				],
				5,
			],
			'max user connections from a grant without limit' => [
				fn (Database $db): int => $db->maxUserConnections(),
				[
					['rows' => [['Variable_name' => 'max_user_connections', 'Value' => '20']]],
					['rows' => [['Grants for friendica@%' => 'GRANT USAGE ON *.* TO `friendica`@`%`']]],
				],
				20,
			],
			'max user connections without limit' => [
				fn (Database $db): int => $db->maxUserConnections(),
				[],
				0,
			],
			'processlist counts blocking processes of the own database' => [
				fn (Database $db): array => $db->processlist(),
				[['rows' => [
					self::process(1, 'friendica', 'Query', 5, 'Sending data', 'SELECT 1'),
					self::process(2, 'friendica', 'Query', 9, 'Sending data', 'SELECT 2'),
					self::process(3, 'friendica', 'Query', 7, 'Locked', 'UPDATE 3'),
					self::process(4, 'friendica', 'Query', 50, 'init', 'SELECT 4'),
					self::process(5, 'other', 'Query', 60, 'Locked', 'SELECT 5'),
					self::process(6, 'friendica', 'Sleep', 70),
				]]],
				['list' => 'Sending data: 2, Locked: 1', 'amount' => 3, 'states' => ['Sending data' => 2, 'Locked' => 1], 'max_time' => 9, 'max_query' => 'SELECT 2'],
			],
		];
	}

	/**
	 * @param array{rows?: array<string, mixed>[], rowCount?: int}[] $results
	 */
	#[DataProvider('dataReturnValues')]
	public function testReturnValues(\Closure $call, array $results, mixed $expected): void
	{
		self::assertSame($expected, $call($this->database(new RecordingPdo(false, $results))));
	}

	public function testEmulatedPreparesCastFieldsByColumnType(): void
	{
		$tables = ['contact' => ['fields' => [
			'id'     => ['type' => 'int unsigned'],
			'uid'    => ['type' => 'mediumint unsigned'],
			'rating' => ['type' => 'float'],
			'name'   => ['type' => 'varchar(255)'],
		]]];

		$connection = new RecordingPdo(true, [[], ['rows' => [['id' => '5', 'rating' => '1.5', 'name' => '7']]]]);
		$db         = $this->database($connection, $tables);

		$db->insert('contact', ['uid' => '1', 'rating' => '0.5', 'name' => 7, 'other' => '2']);
		$row = $db->selectFirst('contact', ['id', 'rating', 'name'], ['id' => 5]);

		self::assertSame([
			['INSERT INTO `contact` (`uid`, `rating`, `name`, `other`) VALUES (?, ?, ?, ?)', [1, '0.5', 7, '2']],
			['SELECT `id`, `rating`, `name` FROM `contact` WHERE (`id` = ?) LIMIT 1', [5]],
		], $connection->statements);
		self::assertSame(['id' => 5, 'rating' => 1.5, 'name' => '7'], $row);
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
