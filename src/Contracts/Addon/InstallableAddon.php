<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Addon;

/**
 * For addons that have something to do when they are enabled or disabled.
 * An update disables and enables the addon again.
 *
 * @internal No BC promise until the official addons have proven it
 */
interface InstallableAddon
{
	public function install(): void;

	public function uninstall(): void;
}
