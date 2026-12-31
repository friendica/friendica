<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\Render\TemplateEngine;

/**
 * Keeps the variables of each rendered template instead of rendering it.
 */
final class RecordingTemplateEngine extends TemplateEngine
{
	/** @var string */
	public static $name = 'recording';

	/** @var array<string, array<string, mixed>> */
	public static array $vars = [];

	public function __construct(string $theme, array $theme_info)
	{
		$this->theme      = $theme;
		$this->theme_info = $theme_info;
	}

	public static function reset(): void
	{
		self::$vars = [];
	}

	public function testInstall(?array &$errors = null) {}

	public function replaceMacros(string $template, array $vars): string
	{
		self::$vars[$template] = $vars;

		return '';
	}

	public function getTemplateFile(string $file, string $subDir = '')
	{
		return $file;
	}
}
