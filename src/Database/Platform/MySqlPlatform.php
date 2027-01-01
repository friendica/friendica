<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Database\Platform;

use Friendica\Database\Capability\IDatabasePlatform;
use Friendica\Database\DBA;
use Friendica\Database\InsertMode;
use Friendica\Database\ServerProcess;

/**
 * SQL dialect of MySQL and MariaDB
 */
class MySqlPlatform implements IDatabasePlatform
{
	private const ERROR_DEADLOCK    = 1213;
	private const ERROR_SERVER_GONE = 2006;

	public function buildLimit(int $count, ?int $offset = null): string
	{
		if ($offset === null) {
			return ' LIMIT ' . $count;
		}

		return ' LIMIT ' . $offset . ', ' . $count;
	}

	public function buildRandomOrder(): string
	{
		return 'RAND()';
	}

	public function buildGroupConcat(string $column, string $separator, int $limit): string
	{
		return "GROUP_CONCAT(REPLACE(" . $column . ", '" . $separator . "', ' ') SEPARATOR '" . $separator . "' LIMIT " . $limit . ")";
	}

	public function buildFulltextCondition(string $column, string $terms): array
	{
		return ['MATCH (' . DBA::quoteIdentifier($column) . ') AGAINST (? IN BOOLEAN MODE)', $terms];
	}

	public function buildInsert(string $table, array $fields, InsertMode $mode): array
	{
		$sql = 'INSERT ';

		if ($mode === InsertMode::Ignore) {
			$sql .= 'IGNORE ';
		}

		$sql .= 'INTO ' . DBA::quoteIdentifier($table) . ' (' . $this->buildFieldList(array_keys($fields)) . ') VALUES (' . $this->buildPlaceholders(count($fields)) . ')';

		$values = array_values($fields);

		if ($mode !== InsertMode::Update) {
			return [$sql, $values];
		}

		$sql .= ' ON DUPLICATE KEY UPDATE ' . implode(' = ?, ', array_map(DBA::quoteIdentifier(...), array_keys($fields))) . ' = ?';

		return [$sql, array_merge($values, $values)];
	}

	public function buildBatchInsert(string $table, array $fields, int $rows, InsertMode $mode): string
	{
		$sql = 'INSERT ';

		if ($mode === InsertMode::Ignore) {
			$sql .= 'IGNORE ';
		}

		$row = '(' . $this->buildPlaceholders(count($fields)) . ')';

		return $sql . 'INTO ' . DBA::quoteIdentifier($table) . ' (' . $this->buildFieldList($fields) . ') VALUES ' . implode(', ', array_fill(0, $rows, $row));
	}

	public function buildReplace(string $table, array $fields): string
	{
		return 'REPLACE ' . DBA::quoteIdentifier($table) . ' (' . $this->buildFieldList($fields) . ') VALUES (' . $this->buildPlaceholders(count($fields)) . ')';
	}

	public function buildUpdatePrefix(string $table, bool $ignore): string
	{
		return 'UPDATE ' . ($ignore ? 'IGNORE ' : '') . DBA::quoteIdentifier($table);
	}

	public function buildLockTable(string $table): string
	{
		return 'LOCK TABLES ' . DBA::quoteIdentifier($table) . ' WRITE';
	}

	public function buildUnlockTables(): string
	{
		return 'UNLOCK TABLES';
	}

	public function isDeadlock(string $sqlState, int $errorCode): bool
	{
		return $errorCode === self::ERROR_DEADLOCK;
	}

	public function isConnectionLost(string $sqlState, int $errorCode): bool
	{
		return $errorCode === self::ERROR_SERVER_GONE;
	}

	public function buildProcessList(): string
	{
		return 'SHOW PROCESSLIST';
	}

	public function toServerProcess(array $row): ServerProcess
	{
		return new ServerProcess(
			(int) $row['Id'],
			isset($row['db']) ? (string) $row['db'] : null,
			$row['Command'] === 'Sleep',
			(int) $row['Time'],
			trim((string) $row['State']),
			(string) $row['Info'],
		);
	}

	public function buildKillProcess(): string
	{
		return 'KILL ?';
	}

	public function buildSelectVariable(): string
	{
		return 'SHOW GLOBAL VARIABLES WHERE `Variable_name` = ?';
	}

	public function buildSelectSessionVariable(): string
	{
		return 'SHOW VARIABLES WHERE `Variable_name` = ?';
	}

	public function buildSelectStatus(): string
	{
		return 'SHOW GLOBAL STATUS WHERE `Variable_name` = ?';
	}

	public function buildListGrants(): string
	{
		return 'SHOW GRANTS';
	}

	public function connectionLimitFromGrant(string $grant): ?int
	{
		if (stripos($grant, 'GRANT USAGE ON') === false) {
			return null;
		}

		if (!preg_match('/WITH MAX_USER_CONNECTIONS (\d+)/', $grant, $match)) {
			return null;
		}

		return (int) $match[1];
	}

	/**
	 * @param string[] $fields
	 */
	private function buildFieldList(array $fields): string
	{
		return implode(', ', array_map(DBA::quoteIdentifier(...), $fields));
	}

	private function buildPlaceholders(int $count): string
	{
		return implode(', ', array_fill(0, $count, '?'));
	}
}
