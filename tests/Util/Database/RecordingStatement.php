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
 * Statement of RecordingPdo that records the bound values on execute()
 */
class RecordingStatement extends PDOStatement
{
	/** @var array<int|string, mixed> */
	private array $bound = [];

	/** @var array<string, mixed>[] */
	private array $rows = [];

	private int $rowCount = 0;

	/** @var array{0: string, 1: ?int, 2: ?string} */
	private array $errorInfo = ['00000', null, null];

	public function __construct(private readonly RecordingPdo $pdo, private readonly string $sql) {}

	public function bindParam(int|string $param, mixed &$var, int $type = PDO::PARAM_STR, int $maxLength = 0, mixed $driverOptions = null): bool
	{
		$this->bound[$param] = &$var;

		return true;
	}

	public function execute(?array $params = null): bool
	{
		$result = $this->pdo->record($this->sql, array_values($this->bound));

		if (isset($result['error'])) {
			$this->errorInfo = $result['error'];
			return false;
		}

		$this->rows     = $result['rows']     ?? [];
		$this->rowCount = $result['rowCount'] ?? count($this->rows);

		return true;
	}

	public function errorInfo(): array
	{
		return $this->errorInfo;
	}

	public function rowCount(): int
	{
		return $this->rowCount;
	}

	public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
	{
		return array_shift($this->rows) ?? false;
	}

	public function closeCursor(): bool
	{
		return true;
	}
}
