<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Theme;

/**
 * For themes with settings for the whole site, which the admins can change.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface ProvidesThemeAdminSettings
{
	/**
	 * The form with the settings for the whole site
	 */
	public function getAdminSettingsContent(): string;

	/**
	 * Saves the settings for the whole site
	 *
	 * @param array<string, mixed> $request The submitted form
	 */
	public function saveAdminSettings(array $request): void;
}
