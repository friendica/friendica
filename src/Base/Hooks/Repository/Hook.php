<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Base\Hooks\Repository;

use Friendica\Base\Database\Database;

/**
 * The only access to the table `hook`
 *
 * @internal Use `Friendica\Base\Hooks\HookRegistry`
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
		return $this->database->selectToArray(self::TABLE, ['hook', 'file', 'function'], [], ['order' => ['priority' => 'desc', 'file']]);
	}

	public function exists(string $hook, string $file, string $function): bool
	{
		return $this->database->exists(self::TABLE, ['hook' => $hook, 'file' => $file, 'function' => $function]);
	}

	public function insert(string $hook, string $file, string $function, int $priority): bool
	{
		return $this->database->insert(self::TABLE, ['hook' => $hook, 'file' => $file, 'function' => $function, 'priority' => $priority]);
	}

	public function deleteHook(string $hook, string $file, string $function): bool
	{
		return $this->delete(['hook' => $hook, 'file' => $file, 'function' => $function]);
	}

	public function deleteByFile(string $file): bool
	{
		return $this->delete(['file' => $file]);
	}

	/**
	 * Removes the hooks of every file in the folder of a theme
	 */
	public function deleteByThemeFolder(string $themeId): bool
	{
		return $this->delete(['`file` LIKE ?', "view/theme/$themeId/%"]);
	}

	/**
	 * Removes the hooks of the main file of an addon, no matter if it was registered with a relative or absolute path
	 */
	public function deleteByAddon(string $addonId): bool
	{
		return $this->delete(['`file` LIKE ?', "%/$addonId/$addonId.php"]);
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
