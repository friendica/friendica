<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Core\Hooks\Repository;

use Friendica\Database\Database;

/**
 * The only access to the table `hook`
 *
 * @internal Use `Friendica\Core\Hooks\HookRegistry`
 */
final readonly class Hook
{
	private const TABLE = 'hook';

	public function __construct(private Database $database) {}

	/**
	 * @return array{hook: string, file: string, function: string}[] all hooks, the ones with the highest priority first
	 */
	public function selectAll(): array
	{
		return $this->database->selectToArray(self::TABLE, ['hook', 'file', 'function'], [], ['order' => ['priority' => 'desc', 'file']]) ?: [];
	}

	public function exists(string $hook, string $file, string $function): bool
	{
		return $this->database->exists(self::TABLE, ['hook' => $hook, 'file' => $file, 'function' => $function]);
	}

	public function insert(string $hook, string $file, string $function, int $priority): bool
	{
		return $this->database->insert(self::TABLE, ['hook' => $hook, 'file' => $file, 'function' => $function, 'priority' => $priority]);
	}

	/**
	 * @param array<int|string, mixed> $condition
	 *
	 * @return bool false if the query failed, true even if no row matched
	 */
	public function delete(array $condition): bool
	{
		return $this->database->delete(self::TABLE, $condition);
	}
}
