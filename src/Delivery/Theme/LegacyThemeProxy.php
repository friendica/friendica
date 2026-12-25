<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Theme;

use Friendica\Base\App\AppHelper;
use Friendica\Base\Util\Strings;

/**
 * A theme built from functions in view/theme/<id>/theme.php and config.php
 *
 * @internal
 */
final readonly class LegacyThemeProxy implements ManagedTheme
{
	public function __construct(private string $id, private string $themeFile, private AppHelper $appHelper) {}

	public function load(): bool
	{
		if (!is_file($this->themeFile)) {
			return false;
		}

		include_once $this->themeFile;

		return true;
	}

	public function install(): void
	{
		$this->call('_install');
	}

	public function uninstall(): void
	{
		$this->call('_uninstall');
	}

	public function hasSettings(): bool
	{
		return $this->getConfigFile() !== null;
	}

	public function hasAdminSettings(): bool
	{
		return $this->loadOwnConfig() && function_exists('theme_admin');
	}

	public function getSettingsContent(): string
	{
		return $this->loadConfig() && function_exists('theme_content') ? (string) theme_content($this->appHelper) : '';
	}

	public function saveSettings(array $request): void
	{
		if ($this->loadConfig() && function_exists('theme_post')) {
			theme_post($this->appHelper);
		}
	}

	public function canSaveAdminSettings(): bool
	{
		return $this->loadOwnConfig() && function_exists('theme_admin_post');
	}

	public function getAdminSettingsContent(): string
	{
		return $this->loadOwnConfig() && function_exists('theme_admin') ? (string) theme_admin($this->appHelper) : '';
	}

	public function saveAdminSettings(array $request): void
	{
		if ($this->loadOwnConfig() && function_exists('theme_admin_post')) {
			theme_admin_post();
		}
	}

	public function getThemeColor(?int $uid = null): ?string
	{
		return $this->callColor('_get_theme_color', $uid);
	}

	public function getBackgroundColor(?int $uid = null): ?string
	{
		return $this->callColor('_get_background_color', $uid);
	}

	private function loadConfig(): bool
	{
		$file = $this->getConfigFile();

		if ($file === null) {
			return false;
		}

		require_once $file;

		return true;
	}

	/**
	 * The config file of the theme or, if it has none, the one of the base theme
	 */
	private function getConfigFile(): ?string
	{
		$file = dirname($this->themeFile) . '/config.php';

		if (is_file($file)) {
			return $file;
		}

		$baseTheme = $this->appHelper->getThemeInfoValue('extends') ?? '';
		$file      = dirname($this->themeFile, 2) . '/' . Strings::sanitizeFilePathItem($baseTheme) . '/config.php';

		return $baseTheme !== '' && is_file($file) ? $file : null;
	}

	/**
	 * The admin settings are never inherited from the parent theme
	 */
	private function loadOwnConfig(): bool
	{
		$file = dirname($this->themeFile) . '/config.php';

		if (!is_file($file)) {
			return false;
		}

		require_once $file;

		return true;
	}

	private function call(string $suffix): void
	{
		$this->load();

		$function = $this->id . $suffix;

		if (function_exists($function)) {
			$function();
		}
	}

	private function callColor(string $suffix, ?int $uid): ?string
	{
		if (!$this->load()) {
			return null;
		}

		$function = Strings::sanitizeFilePathItem($this->id) . $suffix;

		if (!function_exists($function)) {
			return null;
		}

		$color = $function($uid);

		return $color === null ? null : (string) $color;
	}
}
