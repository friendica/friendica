<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Theme;

use Dice\Dice;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Hook;
use Friendica\Core\Theme\ThemeHelper;
use Friendica\Core\Theme\ThemeInfo;
use Friendica\Util\Profiler;
use Friendica\Util\Strings;
use Psr\Log\LoggerInterface;

/**
 * Manages the lifecycle of all themes
 *
 * @internal
 */
final readonly class ThemeManager implements ThemeHelper
{
	private ThemeFactory $factory;

	public function __construct(
		private string $themePath,
		private Dice $dice,
		private IManageConfigValues $config,
		private LoggerInterface $logger,
		private Profiler $profiler,
	) {
		$this->factory = new ThemeFactory($themePath, $dice);
	}

	public function getAllowedList(): array
	{
		$allowedThemes = [];

		foreach (explode(',', str_replace(' ', '', (string) $this->config->get('system', 'allowed_themes'))) as $theme) {
			$theme = Strings::sanitizeFilePathItem(trim($theme));

			if (strlen($theme) && is_dir($this->themePath . '/' . $theme)) {
				$allowedThemes[] = $theme;
			}
		}

		return array_unique($allowedThemes);
	}

	public function setAllowedList(array $allowedThemes): void
	{
		$this->config->set('system', 'allowed_themes', implode(',', array_unique($allowedThemes)));
	}

	public function getInfo(string $themeId): ThemeInfo
	{
		$themeId = Strings::sanitizeFilePathItem($themeId);

		$experimental = file_exists($this->themePath . '/' . $themeId . '/experimental');
		$unsupported  = file_exists($this->themePath . '/' . $themeId . '/unsupported');

		$file = $this->factory->getMainFile($themeId);

		if (!is_file($file)) {
			return ThemeInfo::fromString($themeId, '', $experimental, $unsupported);
		}

		$this->profiler->startRecording('file');
		$raw = file_get_contents($file);
		$this->profiler->stopRecording();

		$comment = $raw !== false && preg_match('|/\*.*\*/|msU', $raw, $matches) ? $matches[0] : '';

		return ThemeInfo::fromString($themeId, $comment, $experimental, $unsupported);
	}

	public function install(string $themeId): bool
	{
		$themeId = Strings::sanitizeFilePathItem($themeId);

		// silently fail if theme was removed or if $themeId is funky
		if (!$this->factory->themeExists($themeId)) {
			return false;
		}

		try {
			$theme = $this->factory->create($themeId);

			if (!$theme->load()) {
				return false;
			}

			$theme->install();

			$allowedThemes   = $this->getAllowedList();
			$allowedThemes[] = $themeId;
			$this->setAllowedList($allowedThemes);

			return true;
		} catch (\Throwable $e) {
			$this->logger->error('Theme installation failed', ['theme' => $themeId, 'error' => $e->getMessage()]);

			return false;
		}
	}

	public function uninstall(string $themeId): bool
	{
		$themeId = Strings::sanitizeFilePathItem($themeId);

		// silently fail if theme was removed or if $themeId is funky
		if ($this->factory->themeExists($themeId)) {
			try {
				$theme = $this->factory->create($themeId);

				$theme->load();
				$theme->uninstall();
			} catch (\Throwable $th) {
				// A broken theme must still be removable
				$this->logger->error('Theme {theme} could not be uninstalled cleanly', ['theme' => $themeId, 'exception' => $th]);
			}

			Hook::delete(['file' => 'view/theme/' . $themeId . '/theme.php']);
		}

		$allowedThemes = $this->getAllowedList();
		$key           = array_search($themeId, $allowedThemes);

		if ($key === false) {
			return false;
		}

		unset($allowedThemes[$key]);
		$this->setAllowedList($allowedThemes);

		return true;
	}

	public function hasSettings(string $themeId): bool
	{
		return $this->getTheme($themeId)?->hasSettings() ?? false;
	}

	public function hasAdminSettings(string $themeId): bool
	{
		return $this->getTheme($themeId)?->hasAdminSettings() ?? false;
	}

	public function getSettingsContent(string $themeId): ?string
	{
		$theme = $this->getTheme($themeId);

		return $theme?->hasSettings() ? $theme->getSettingsContent() : null;
	}

	public function saveSettings(string $themeId): bool
	{
		$theme = $this->getTheme($themeId);

		if ($theme === null || !$theme->hasSettings()) {
			return false;
		}

		$theme->saveSettings();

		return true;
	}

	public function getAdminSettingsContent(string $themeId): ?string
	{
		$theme = $this->getTheme($themeId);

		return $theme?->hasAdminSettings() ? $theme->getAdminSettingsContent() : null;
	}

	public function saveAdminSettings(string $themeId): bool
	{
		$theme = $this->getTheme($themeId);

		if ($theme === null || !$theme->canSaveAdminSettings()) {
			return false;
		}

		$theme->saveAdminSettings();

		return true;
	}

	public function canSaveAdminSettings(string $themeId): bool
	{
		return $this->getTheme($themeId)?->canSaveAdminSettings() ?? false;
	}

	public function getThemeColor(string $themeId, ?int $uid = null): ?string
	{
		return $this->getTheme($themeId)?->getThemeColor($uid);
	}

	public function getBackgroundColor(string $themeId, ?int $uid = null): ?string
	{
		return $this->getTheme($themeId)?->getBackgroundColor($uid);
	}

	/**
	 * Returns the theme with the code loaded and, if it is driven by events, started
	 */
	private function getTheme(string $themeId): ?ManagedTheme
	{
		$themeId = Strings::sanitizeFilePathItem($themeId);

		// silently fail if theme was removed or if $themeId is funky
		if (!$this->factory->themeExists($themeId)) {
			return null;
		}

		try {
			$theme = $this->factory->create($themeId);
		} catch (\Throwable $th) {
			$this->logger->error('Theme {theme} could not be started', ['theme' => $themeId, 'exception' => $th]);

			return null;
		}

		return $theme->load() ? $theme : null;
	}
}
