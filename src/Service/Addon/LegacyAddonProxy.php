<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

/**
 * An addon built from functions in addon/<id>/<id>.php
 *
 * @internal
 */
final readonly class LegacyAddonProxy implements ManagedAddon
{
	public function __construct(private string $id, private string $mainFile) {}

	public function getMainFile(): string
	{
		return $this->mainFile;
	}

	public function load(): bool
	{
		// A file that can't be read is treated like a missing one, it must not end in a fatal error
		if (!is_file($this->mainFile) || !is_readable($this->mainFile)) {
			return false;
		}

		require_once $this->mainFile;

		return true;
	}

	public function install(): void
	{
		$this->call('_install');
	}

	public function uninstall(): void
	{
		$this->call('_uninstall');
	}

	public function hasAdminSettings(): bool
	{
		return function_exists($this->id . '_addon_admin');
	}

	private function call(string $suffix): void
	{
		$function = $this->id . $suffix;

		if (function_exists($function)) {
			$function();
		}
	}
}
