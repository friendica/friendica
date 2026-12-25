<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Theme;

use Friendica\DI;
use Friendica\Domain\User\Profile;
use Friendica\Base\Util\Strings;

/**
 * Some functions to handle themes
 */
class Theme
{
	public static function getAllowedList(): array
	{
		return DI::themeHelper()->getAllowedList();
	}

	public static function setAllowedList(array $allowed_themes)
	{
		DI::themeHelper()->setAllowedList($allowed_themes);
	}

	/**
	 * Parse theme comment in search of theme infos.
	 *
	 * like
	 * \code
	 * ..* Name: My Theme
	 *   * Description: My Cool Theme
	 * . * Version: 1.2.3
	 *   * Author: John <profile url>
	 *   * Maintainer: Jane <profile url>
	 *   *
	 * \endcode
	 * @param string $theme the name of the theme
	 * @return array
	 */
	public static function getInfo(string $theme): array
	{
		return DI::themeHelper()->getInfo($theme)->toArray();
	}

	/**
	 * Returns the theme's screenshot.
	 *
	 * The screenshot is expected as view/theme/$theme/screenshot.[png|jpg].
	 *
	 * @param string $theme The name of the theme
	 * @return string
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	public static function getScreenshot(string $theme): string
	{
		$theme = Strings::sanitizeFilePathItem($theme);

		$exts = ['.png', '.jpg'];
		foreach ($exts as $ext) {
			if (file_exists('view/theme/' . $theme . '/screenshot' . $ext)) {
				return DI::baseUrl() . '/view/theme/' . $theme . '/screenshot' . $ext;
			}
		}
		return DI::baseUrl() . '/images/blank.png';
	}

	/**
	 * Uninstalls given theme name
	 *
	 * @param string $theme Name of theme
	 * @return bool true on success
	 */
	public static function uninstall(string $theme)
	{
		return DI::themeHelper()->uninstall($theme);
	}

	/**
	 * Installs given theme name
	 *
	 * @param string $theme Name of theme
	 * @return bool true on success
	 */
	public static function install(string $theme): bool
	{
		return DI::themeHelper()->install($theme);
	}

	/**
	 * Get the full path to relevant theme files by filename
	 *
	 * This function searches in order in the current theme directory, in the current theme parent directory, and lastly
	 * in the base view/ folder.
	 *
	 * @param string $file Filename
	 * @return string Path to the file or empty string if the file isn't found
	 * @throws \Exception
	 */
	public static function getPathForFile(string $file): string
	{
		$appHelper = DI::appHelper();

		$theme = $appHelper->getCurrentTheme();

		$parent = Strings::sanitizeFilePathItem($appHelper->getThemeInfoValue('extends', $theme));

		$paths = [
			"view/theme/$theme/$file",
			"view/theme/$parent/$file",
			"view/$file",
		];

		foreach ($paths as $path) {
			if (file_exists($path)) {
				return $path;
			}
		}

		return '';
	}

	/**
	 * Return relative path to theme stylesheet file
	 *
	 * Provide a sane default if nothing is chosen or the specified theme does not exist.
	 *
	 * @param string $theme Theme name
	 * @return string
	 */
	public static function getStylesheetPath(string $theme): string
	{
		$theme = Strings::sanitizeFilePathItem($theme);

		if (!file_exists('view/theme/' . $theme . '/style.php')) {
			return 'view/theme/' . $theme . '/style.css';
		}

		$appHelper = DI::appHelper();

		$query_params = [];

		$puid = Profile::getThemeUid($appHelper);
		if ($puid) {
			$query_params['puid'] = $puid;
		}

		return 'view/theme/' . $theme . '/style.pcss' . (!empty($query_params) ? '?' . http_build_query($query_params) : '');
	}

	/**
	 * Returns the path of the provided theme
	 *
	 * @param string $theme Theme name
	 * @return string|null
	 *
	 * @deprecated 2026.11 The ThemeManager finds the config file of a theme itself
	 */
	public static function getConfigFile(string $theme)
	{
		$theme = Strings::sanitizeFilePathItem($theme);

		$appHelper  = DI::appHelper();
		$base_theme = $appHelper->getThemeInfoValue('extends') ?? '';

		if (file_exists("view/theme/$theme/config.php")) {
			return "view/theme/$theme/config.php";
		}
		if ($base_theme && file_exists("view/theme/$base_theme/config.php")) {
			return "view/theme/$base_theme/config.php";
		}
		return null;
	}

	/**
	 * Returns the background color of the provided theme if available.
	 *
	 * @param string   $theme Theme name
	 * @param int|null $uid   Current logged-in user id
	 * @return string|null
	 */
	public static function getBackgroundColor(string $theme, ?int $uid = null)
	{
		return DI::themeHelper()->getBackgroundColor($theme, $uid);
	}

	/**
	 * Returns the theme color of the provided theme if available.
	 *
	 * @param string   $theme
	 * @param int|null $uid   Current logged-in user id
	 * @return string|null
	 */
	public static function getThemeColor(string $theme, ?int $uid = null)
	{
		return DI::themeHelper()->getThemeColor($theme, $uid);
	}
}
