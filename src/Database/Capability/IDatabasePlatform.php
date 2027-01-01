<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Database\Capability;

use Friendica\Database\InsertMode;
use Friendica\Database\ServerProcess;

/**
 * SQL dialect and error codes of a database server
 *
 * Builds the statement parts that a runtime translation of backtick identifiers cannot cover.
 * Identifiers stay quoted with backticks, see DBA::quoteIdentifier().
 */
interface IDatabasePlatform
{
	/**
	 * Builds the limit clause with a leading space
	 */
	public function buildLimit(int $count, ?int $offset = null): string;

	/**
	 * Builds the expression for a random sort order
	 */
	public function buildRandomOrder(): string;

	/**
	 * Builds the aggregate that joins the first values of a group
	 *
	 * Separators inside of the values are replaced by a space.
	 *
	 * @param string $column    Quoted column
	 * @param string $separator Becomes part of the statement, must be valid UTF-8 without quotes and backslashes
	 */
	public function buildGroupConcat(string $column, string $separator, int $limit): string;

	/**
	 * Builds the condition that searches a column with a FULLTEXT index
	 *
	 * @param string $terms Search terms in the boolean mode syntax of MySQL
	 *
	 * @return array{0: string, 1: string} Condition and its parameter
	 */
	public function buildFulltextCondition(string $column, string $terms): array;

	/**
	 * Builds a single row insert
	 *
	 * @param array<string, mixed> $fields Values keyed by field name
	 *
	 * @return array{0: string, 1: list<mixed>} Statement and its parameters
	 */
	public function buildInsert(string $table, array $fields, InsertMode $mode): array;

	/**
	 * Builds a multi row insert with one placeholder per field and row
	 *
	 * InsertMode::Update is not supported for multiple rows and behaves like InsertMode::Default.
	 *
	 * @param string[] $fields Field names
	 */
	public function buildBatchInsert(string $table, array $fields, int $rows, InsertMode $mode): string;

	/**
	 * Builds an insert that replaces rows with the same primary or unique key
	 *
	 * @param string[] $fields Field names
	 */
	public function buildReplace(string $table, array $fields): string;

	/**
	 * Builds the start of an update statement up to the table name
	 */
	public function buildUpdatePrefix(string $table, bool $ignore): string;

	/**
	 * Builds the statement that locks a table for exclusive write access
	 */
	public function buildLockTable(string $table): string;

	/**
	 * Builds the statement that releases all table locks
	 */
	public function buildUnlockTables(): string;

	/**
	 * Whether the statement failed because of a deadlock and can be repeated
	 */
	public function isDeadlock(string $sqlState, int $errorCode): bool;

	/**
	 * Whether the statement failed because the server connection was lost
	 */
	public function isConnectionLost(string $sqlState, int $errorCode): bool;

	/**
	 * Builds the statement that lists the connections visible to the current user
	 *
	 * Each row goes through toServerProcess().
	 */
	public function buildProcessList(): string;

	/**
	 * Turns a row of the process list into a process
	 *
	 * @param array<string, mixed> $row
	 */
	public function toServerProcess(array $row): ServerProcess;

	/**
	 * Builds the statement that ends a connection, with one placeholder for its id
	 */
	public function buildKillProcess(): string;

	/**
	 * Builds the statement that reads a global server setting, with one placeholder for its name
	 *
	 * The result has at most one row, with the value in the column `Value`.
	 */
	public function buildSelectVariable(): string;

	/**
	 * Builds the statement that reads a server setting of the current session, with one placeholder for its name
	 *
	 * The result has at most one row, with the value in the column `Value`.
	 */
	public function buildSelectSessionVariable(): string;

	/**
	 * Builds the statement that reads a global status counter, with one placeholder for its name
	 *
	 * The result has at most one row, with the value in the column `Value`.
	 */
	public function buildSelectStatus(): string;

	/**
	 * Builds the statement that lists the privileges of the current user
	 *
	 * The first column of each row goes through connectionLimitFromGrant().
	 */
	public function buildListGrants(): string;

	/**
	 * Reads the connection limit of the current user from one privilege
	 *
	 * @return ?int The limit, or null if the privilege doesn't set one
	 */
	public function connectionLimitFromGrant(string $grant): ?int;
}
