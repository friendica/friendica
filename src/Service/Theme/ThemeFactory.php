<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Theme;

use Friendica\AppHelper;

/**
 * Creates the object for a theme
 *
 * @internal
 */
final class ThemeFactory
{
	private const THEME_FILE = 'theme.php';

	/** @var array<string, ManagedTheme> */
	private array $themes = [];

	public function __construct(private readonly string $themePath, private readonly AppHelper $appHelper) {}

	public function getThemePath(): string
	{
		return $this->themePath;
	}

	public function themeExists(string $themeId): bool
	{
		return is_file($this->getMainFile($themeId));
	}

	/**
	 * Returns the file that holds the description of the theme
	 */
	public function getMainFile(string $themeId): string
	{
		return $this->themePath . '/' . $themeId . '/' . self::THEME_FILE;
	}

	public function create(string $themeId): ManagedTheme
	{
		return $this->themes[$themeId] ??= new LegacyThemeProxy($themeId, $this->getMainFile($themeId), $this->appHelper);
	}
}
