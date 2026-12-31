<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util\Database;

use PDO;
use PDOStatement;

/**
 * PDO without a server that records every statement it executes
 *
 * Each executed statement takes the next entry of the result queue, or no rows when the queue is empty.
 */
class RecordingPdo extends PDO
{
	/** @var array{0: string, 1: array}[] */
	public array $statements = [];

	/** @var array<int, mixed> */
	private array $attributes = [];

	/** @var array{0: string, 1: ?int, 2: ?string} */
	private array $errorInfo = ['00000', null, null];

	/**
	 * @param array{rows?: array<string, mixed>[], rowCount?: int, error?: array{0: string, 1: int, 2: string}}[] $results
	 */
	public function __construct(bool $emulatePrepares = false, private array $results = [])
	{
		// The parent constructor connects to a server, so it is skipped on purpose
		$this->attributes[PDO::ATTR_EMULATE_PREPARES] = $emulatePrepares;
	}

	public function getAttribute(int $attribute): mixed
	{
		return $this->attributes[$attribute] ?? false;
	}

	public function setAttribute(int $attribute, mixed $value): bool
	{
		$this->attributes[$attribute] = $value;

		return true;
	}

	public function errorInfo(): array
	{
		return $this->errorInfo;
	}

	public function inTransaction(): bool
	{
		return false;
	}

	public function quote(string $string, int $type = PDO::PARAM_STR): string|false
	{
		return "'" . addslashes($string) . "'";
	}

	public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
	{
		$statement = new RecordingStatement($this, $query);
		if (!$statement->execute()) {
			$this->errorInfo = $statement->errorInfo();
			return false;
		}

		return $statement;
	}

	public function prepare(string $query, array $options = []): PDOStatement|false
	{
		return new RecordingStatement($this, $query);
	}

	/**
	 * @return array{rows?: array<string, mixed>[], rowCount?: int, error?: array{0: string, 1: int, 2: string}}
	 */
	public function record(string $sql, array $params): array
	{
		$this->statements[] = [$sql, $params];

		return array_shift($this->results) ?? [];
	}
}
