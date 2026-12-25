<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Addon;

/**
 * For addons that have something to do when they are enabled or disabled
 *
 * @internal Proof of concept, no BC promise yet
 */
interface InstallableAddon
{
	public function install(): void;

	public function uninstall(): void;
}
