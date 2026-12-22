<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Core\Theme;

use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Manages the themes of the node
 *
 * @internal Use `Friendica\Core\Theme`
 */
interface ThemeHelper
{
	/**
	 * Registers the listeners of the allowed themes that have a bootstrap.php.
	 *
	 * The listeners only run while their theme is in use.
	 */
	public function bootThemes(EventDispatcherInterface $eventDispatcher): void;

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
	 * Starts the theme in use, if it has a bootstrap.php
	 *
	 * @param array<class-string, object> $instances Services that already exist and should be handed out as they are
	 *
	 * @return bool false if the theme isn't driven by events and has to be started the old way
	 */
	public function startTheme(string $themeId, array $instances = []): bool;

	/**
	 * Whether the theme has a bootstrap.php and so is driven by events
	 */
	public function isBootstrapTheme(string $themeId): bool;

	/**
	 * The settings form of the current user, null if the theme has none
	 */
	public function getSettingsContent(string $themeId): ?string;

	/**
	 * Saves the settings of the current user, false if the theme has none
	 *
	 * @param array<string, mixed> $request The submitted form
	 */
	public function saveSettings(string $themeId, array $request): bool;

	/**
	 * The settings form for the site, null if the theme has none
	 */
	public function getAdminSettingsContent(string $themeId): ?string;

	/**
	 * Saves the settings for the site, false if the theme has none
	 *
	 * @param array<string, mixed> $request The submitted form
	 */
	public function saveAdminSettings(string $themeId, array $request): bool;

	public function hasSettings(string $themeId): bool;

	public function hasAdminSettings(string $themeId): bool;

	/**
	 * Whether the theme handles the submitted form of the admin settings
	 */
	public function canSaveAdminSettings(string $themeId): bool;

	public function getThemeColor(string $themeId, ?int $uid = null): ?string;

	public function getBackgroundColor(string $themeId, ?int $uid = null): ?string;
}
