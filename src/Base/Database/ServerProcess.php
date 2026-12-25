<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Base\Database;

/**
 * One connection of the database server process list
 */
final readonly class ServerProcess
{
	/**
	 * @param ?string $database Selected database, null if none
	 * @param bool    $sleeping Whether the connection waits for a statement
	 * @param int     $seconds  Seconds in the current state
	 * @param string  $state    What the server does with the statement, empty if nothing
	 * @param string  $query    Running statement, empty if none
	 */
	public function __construct(
		public int $id,
		public ?string $database,
		public bool $sleeping,
		public int $seconds,
		public string $state,
		public string $query,
	) {}
}
