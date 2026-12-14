<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

/**
 * How the AddonManager sees an addon
 *
 * @internal
 */
interface Addon
{
	/**
	 * Loads the code of the addon
	 *
	 * @return bool false if the code can't be loaded
	 */
	public function load(): bool;

	public function install(): void;

	public function uninstall(): void;

	public function hasAdminSettings(): bool;
}
