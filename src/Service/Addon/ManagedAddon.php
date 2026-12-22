<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

/**
 * An addon as the AddonManager sees it
 *
 * @internal
 */
interface ManagedAddon
{
	/**
	 * The file that holds the description of the addon
	 */
	public function getMainFile(): string;

	/**
	 * Loads the code of the addon
	 *
	 * @return bool false if the addon has no file
	 *
	 * @throws \Throwable if the code of the addon is broken
	 */
	public function load(): bool;

	/**
	 * Lets the addon set itself up, the addon has to be loaded
	 */
	public function install(): void;

	/**
	 * Lets the addon clean up after itself, the addon has to be loaded
	 */
	public function uninstall(): void;

	/**
	 * Whether the addon has a settings page for admins, the addon has to be loaded
	 */
	public function hasAdminSettings(): bool;
}
