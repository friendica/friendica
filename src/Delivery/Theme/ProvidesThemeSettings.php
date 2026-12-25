<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Theme;

/**
 * For themes with settings of their own for the users.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface ProvidesThemeSettings
{
	/**
	 * The form with the settings of the current user
	 */
	public function getSettingsContent(): string;

	/**
	 * Saves the settings of the current user
	 *
	 * @param array<string, mixed> $request The submitted form
	 */
	public function saveSettings(array $request): void;
}
