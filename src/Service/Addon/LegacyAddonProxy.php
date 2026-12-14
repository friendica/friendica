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
final readonly class LegacyAddonProxy implements Addon
{
	public function __construct(private string $id, private string $file) {}

	public function load(): bool
	{
		try {
			require_once($this->file);
		} catch (\Error) {
			return false;
		}

		return true;
	}

	public function install(): void
	{
		$this->call('_install');
	}

	public function uninstall(): void
	{
		// The addon may already be removed from the disk
		@include_once($this->file);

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
