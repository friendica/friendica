<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Addon;

/**
 * For addons that have something to do when they are enabled or disabled.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface InstallableAddon
{
	/**
	 * Runs after AddonBootstrap::initAddon() when the addon gets enabled
	 */
	public function install(): void;

	/**
	 * Runs after AddonBootstrap::initAddon() when the addon gets disabled
	 */
	public function uninstall(): void;
}
