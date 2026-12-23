<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Core\Hooks;

use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Hooks\Repository\Hook;

/**
 * Keeps the registered hooks and drops what depends on them when they change
 *
 * @internal Addons use `Friendica\Core\Hook`
 */
final readonly class HookRegistry
{
	public function __construct(private Hook $repository, private ICanCache $cache) {}

	/**
	 * @return array{hook: string, file: string, function: string}[] all hooks, the ones with the highest priority first
	 */
	public function all(): array
	{
		return $this->repository->selectAll();
	}

	/**
	 * Registers a hook, an already registered one stays as it is
	 */
	public function register(string $hook, string $file, string $function, int $priority = 0): bool
	{
		if ($this->repository->exists($hook, $file, $function)) {
			return true;
		}

		return $this->changed($this->repository->insert($hook, $file, $function, $priority));
	}

	public function unregister(string $hook, string $file, string $function): bool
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
	 * Removes the hooks matching a condition of the database layer. Prefer the methods above.
	 *
	 * @param array<int|string, mixed> $condition
	 */
	public function delete(array $condition): bool
	{
		return $this->changed($this->repository->delete($condition));
	}

	/**
	 * Addons can provide routes, so the cached routes are outdated after a change
	 */
	private function changed(bool $result): bool
	{
		if ($result) {
			$this->cache->delete('routerDispatchData');
		}

		return $result;
	}
}
