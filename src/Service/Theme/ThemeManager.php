<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Theme;

use Dice\Dice;
use Friendica\App\BaseURL;
use Friendica\App\Mode;
use Friendica\App\Page;
use Friendica\AppHelper;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Hook;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Session\Capability\IHandleSessions;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Core\Theme\ThemeHelper;
use Friendica\Core\Theme\ThemeInfo;
use Friendica\Util\Profiler;
use Friendica\Util\Strings;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

/**
 * Manages the lifecycle of all themes
 *
 * @internal
 */
final class ThemeManager implements ThemeHelper
{
	/** The services a theme may ask for */
	public const ALLOWED_SERVICES = [
		LoggerInterface::class,
		IManageConfigValues::class,
		IManagePersonalConfigValues::class,
		L10n::class,
		BaseURL::class,
		IHandleUserSessions::class,
		IHandleSessions::class,
		AppHelper::class,
		Page::class,
		Mode::class,
	];

	/** The priority of the listeners of themes: after the ones of the addons */
	public const LISTENER_PRIORITY = -100;

	private readonly ThemeFactory $factory;

	private ?AppHelper $appHelper = null;

	public function __construct(
		private readonly string $themePath,
		private readonly Dice $dice,
		private readonly IManageConfigValues $config,
		private readonly LoggerInterface $logger,
		private readonly Profiler $profiler,
	) {
		$this->factory = new ThemeFactory($themePath, $dice);
	}

	/**
	 * {@inheritDoc}
	 *
	 * A broken theme is logged and skipped.
	 */
	public function bootThemes(EventDispatcherInterface $eventDispatcher): void
	{
		foreach ($this->getAllowedList() as $themeId) {
			if (!$this->factory->hasBootstrap($themeId)) {
				continue;
			}

			try {
				$theme = $this->factory->create($themeId);

				if (!$theme instanceof ThemeProxy) {
					continue;
				}

				$this->checkServices($theme);

				// Check all listeners before one is registered, so a broken theme is skipped as a whole
				$listeners = $theme->getListeners();
			} catch (\Throwable $th) {
				$this->logger->error('Theme {theme} could not be started', ['theme' => $themeId, 'exception' => $th]);

				continue;
			}

			foreach ($listeners as $eventName => $listener) {
				$eventDispatcher->addListener($eventName, $this->wrapListener($themeId, $theme, $listener), self::LISTENER_PRIORITY);
			}
		}
	}

	public function isBootstrapTheme(string $themeId): bool
	{
		return $this->factory->hasBootstrap(Strings::sanitizeFilePathItem($themeId));
	}

	public function startTheme(string $themeId, array $instances = []): bool
	{
		$themeId = Strings::sanitizeFilePathItem($themeId);

		if (!$this->factory->hasBootstrap($themeId)) {
			return false;
		}

		try {
			$theme = $this->factory->create($themeId);

			if ($theme instanceof ThemeProxy) {
				$this->initTheme($theme, $instances);
				$theme->initPage();
			}
		} catch (\Throwable $th) {
			$this->logger->error('Theme {theme} could not be started', ['theme' => $themeId, 'exception' => $th]);
		}

		return true;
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

			if ($theme instanceof ThemeProxy) {
				$this->initTheme($theme);
			}

			if (!$theme->load()) {
				return false;
			}

			// Rows of an older, hook-based version of the theme must not stay
			if ($theme instanceof ThemeProxy) {
				Hook::delete(['file' => 'view/theme/' . $themeId . '/theme.php']);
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

				if ($theme instanceof ThemeProxy) {
					$this->initTheme($theme);
				}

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

		if ($theme === null || !$theme->hasAdminSettings()) {
			return false;
		}

		$theme->saveAdminSettings();

		return true;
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

			if ($theme instanceof ThemeProxy) {
				$this->initTheme($theme);
			}
		} catch (\Throwable $th) {
			$this->logger->error('Theme {theme} could not be started', ['theme' => $themeId, 'exception' => $th]);

			return null;
		}

		return $theme->load() ? $theme : null;
	}

	/**
	 * The listener of a theme that does nothing while the theme isn't in use
	 */
	private function wrapListener(string $themeId, ThemeProxy $theme, callable $listener): \Closure
	{
		return function (object $event, string $eventName, EventDispatcherInterface $dispatcher) use ($themeId, $theme, $listener): void {
			if ($this->getCurrentTheme() !== $themeId) {
				return;
			}

			try {
				$this->initTheme($theme);
			} catch (\Throwable $th) {
				$this->logger->error('Theme {theme} could not be started', ['theme' => $themeId, 'exception' => $th]);

				return;
			}

			$listener($event, $eventName, $dispatcher);
		};
	}

	private function getCurrentTheme(): string
	{
		$this->appHelper ??= $this->dice->create(AppHelper::class);

		return $this->appHelper->getCurrentTheme();
	}

	/**
	 * @param array<class-string, object> $instances
	 *
	 * @throws \Throwable if the theme can't be started
	 */
	private function initTheme(ThemeProxy $theme, array $instances = []): void
	{
		if ($theme->isInitialized()) {
			return;
		}

		$this->checkServices($theme);

		$theme->init(new ThemeContainer($this->dice, $theme->getRequiredDependencies(), $instances));
	}

	/**
	 * @throws \UnexpectedValueException if the theme asks for a service it may not use
	 */
	private function checkServices(ThemeProxy $theme): void
	{
		$denied = array_diff($theme->getRequiredDependencies(), self::ALLOWED_SERVICES);

		if ($denied !== []) {
			throw new \UnexpectedValueException('Themes may not use these services: ' . implode(', ', $denied));
		}
	}
}
