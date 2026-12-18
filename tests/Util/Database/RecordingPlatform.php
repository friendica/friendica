<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util\Database;

use Friendica\Database\InsertMode;
use Friendica\Database\Platform\MySqlPlatform;

/**
 * MySQL platform that records the conflict target of every insert
 */
class RecordingPlatform extends MySqlPlatform
{
	/** @var string[][] */
	public array $targets = [];

	public function buildInsert(string $table, array $fields, InsertMode $mode, array $conflictTarget = []): array
	{
		$this->targets[] = $conflictTarget;

		return parent::buildInsert($table, $fields, $mode, $conflictTarget);
	}
}
