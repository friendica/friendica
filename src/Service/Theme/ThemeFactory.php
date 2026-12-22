<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Theme;

use Friendica\AppHelper;
use Friendica\Theme\ThemeBootstrap;

/**
 * Creates the object for a theme, depending on the files it ships
 *
 * @internal
 */
final class ThemeFactory
{
	private const BOOTSTRAP_FILE = 'bootstrap.php';
	private const THEME_FILE     = 'theme.php';

	/** @var array<string, ManagedTheme> A bootstrap file must only be loaded once */
	private array $themes = [];

	/** @var array<string, \Throwable> */
	private array $failures = [];

	public function __construct(private readonly string $themePath, private readonly AppHelper $appHelper) {}

	public function getThemePath(): string
	{
		return $this->themePath;
	}

	public function themeExists(string $themeId): bool
	{
		return is_file($this->getMainFile($themeId));
	}

	public function hasBootstrap(string $themeId): bool
	{
		return is_file($this->themePath . '/' . $themeId . '/' . self::BOOTSTRAP_FILE);
	}

	/**
	 * Returns the file that holds the description of the theme
	 */
	public function getMainFile(string $themeId): string
	{
		return $this->themePath . '/' . $themeId . '/' . self::THEME_FILE;
	}

	/**
	 * @throws \UnexpectedValueException if the bootstrap file doesn't return a ThemeBootstrap
	 * @throws \Throwable anything the bootstrap file throws
	 */
	public function create(string $themeId): ManagedTheme
	{
		if (isset($this->themes[$themeId])) {
			return $this->themes[$themeId];
		}

		if (isset($this->failures[$themeId])) {
			throw $this->failures[$themeId];
		}

		if (!$this->hasBootstrap($themeId)) {
			return $this->themes[$themeId] = new LegacyThemeProxy($themeId, $this->getMainFile($themeId), $this->appHelper);
		}

		$file = $this->themePath . '/' . $themeId . '/' . self::BOOTSTRAP_FILE;

		try {
			$bootstrap = require $file;

			if (!$bootstrap instanceof ThemeBootstrap) {
				throw new \UnexpectedValueException(sprintf('%s must return an instance of %s.', $file, ThemeBootstrap::class));
			}
		} catch (\Throwable $th) {
			// Loading the file again could end in a "cannot redeclare" fatal error
			$this->failures[$themeId] = $th;

			throw $th;
		}

		return $this->themes[$themeId] = new ThemeProxy($bootstrap);
	}
}
