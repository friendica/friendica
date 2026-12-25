<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Theme;

/**
 * How the ThemeManager sees a theme
 *
 * @internal
 */
interface ManagedTheme
{
	/**
	 * Loads the code of the theme
	 *
	 * @return bool false if the code can't be loaded
	 */
	public function load(): bool;

	public function install(): void;

	public function uninstall(): void;

	public function hasSettings(): bool;

	public function hasAdminSettings(): bool;

	public function getSettingsContent(): string;

	/**
	 * @param array<string, mixed> $request The submitted form, functions of a theme.php read $_POST themselves
	 */
	public function saveSettings(array $request): void;

	public function getAdminSettingsContent(): string;

	public function canSaveAdminSettings(): bool;

	/**
	 * @param array<string, mixed> $request The submitted form, functions of a theme.php read $_POST themselves
	 */
	public function saveAdminSettings(array $request): void;

	public function getThemeColor(?int $uid = null): ?string;

	public function getBackgroundColor(?int $uid = null): ?string;
}
