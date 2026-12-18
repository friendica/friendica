<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Database\Capability;

use Friendica\Database\InsertMode;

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
}
