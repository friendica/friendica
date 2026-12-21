<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Core\Theme;

/**
 * Manages the themes of the node
 *
 * @internal Proof of concept, use `Friendica\Core\Theme`
 */
interface ThemeHelper
{
	/**
	 * @return string[] The installed themes that exist on the disk
	 */
	public function getAllowedList(): array;

	/**
	 * @param string[] $allowedThemes
	 */
	public function setAllowedList(array $allowedThemes): void;

	public function getInfo(string $themeId): ThemeInfo;

	public function install(string $themeId): bool;

	public function uninstall(string $themeId): bool;

	/**
	 * The settings form of the current user, null if the theme has none
	 */
	public function getSettingsContent(string $themeId): ?string;

	/**
	 * Saves the settings of the current user, false if the theme has none
	 */
	public function saveSettings(string $themeId): bool;

	/**
	 * The settings form for the site, null if the theme has none
	 */
	public function getAdminSettingsContent(string $themeId): ?string;

	/**
	 * Saves the settings for the site, false if the theme has none
	 */
	public function saveAdminSettings(string $themeId): bool;

	public function hasSettings(string $themeId): bool;

	public function hasAdminSettings(string $themeId): bool;

	/**
	 * Whether the theme handles the submitted form of the admin settings
	 */
	public function canSaveAdminSettings(string $themeId): bool;

	public function getThemeColor(string $themeId, ?int $uid = null): ?string;

	public function getBackgroundColor(string $themeId, ?int $uid = null): ?string;
}
