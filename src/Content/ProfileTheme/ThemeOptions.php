<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

/**
 * Checks the values that a user enters for the options of a theme.
 *
 * @phpstan-import-type Option from TumblrTheme
 */
final readonly class ThemeOptions
{
	private const MAX_LENGTH = 10000;

	/**
	 * @return array<string, Option> The options that can be changed
	 */
	public function getEditable(TumblrTheme $theme): array
	{
		// Many themes use lists with a single entry as a separator in the form of Tumblr
		return array_filter($theme->options, fn (array $option): bool => $option['type'] !== 'select' || count($option['choices']) > 1);
	}

	/**
	 * @param array<string, string> $values The key is "type:name" in lower case
	 *
	 * @return array<string, string> The valid values that differ from the default of the theme
	 */
	public function getChanged(TumblrTheme $theme, array $values): array
	{
		$changed = [];
		foreach (array_intersect_key($values, $theme->options) as $key => $value) {
			$option = $theme->options[$key];
			if ($this->normalize($option, $value) !== $this->normalize($option, $option['default']) && $this->isValid($option, $value)) {
				$changed[$key] = $value;
			}
		}

		return $changed;
	}

	/**
	 * @param Option $option
	 */
	public function isValid(array $option, string $value): bool
	{
		// The default can be a variable, for example "{TitleColor}"
		if ($value === $option['default']) {
			return true;
		}

		if (mb_strlen($value) > self::MAX_LENGTH) {
			return false;
		}

		return match ($option['type']) {
			'color'  => preg_match('/^(?:#[0-9a-f]{3,8}|[a-z]+|(?:rgb|hsl)a?\([0-9a-z\s.,%\/]+\))$/iD', $value) === 1,
			'font'   => preg_match('/^[\w\s,\'"-]+$/uD', $value) === 1,
			'image'  => $value === '' || preg_match('~^(?:https?:)?//[^\s"\'<>()\\\\]+$~iD', $value) === 1,
			'if'     => in_array($value, ['0', '1'], true),
			'select' => isset($option['choices'][$value]),
			default  => true,
		};
	}

	/**
	 * Converts a value to the format of the form field, browsers only support colors with six digits
	 *
	 * @param Option $option
	 */
	public function normalize(array $option, string $value): string
	{
		return match ($option['type']) {
			// The default can be a variable, its name has to stay as it is
			'color' => str_starts_with($value, '#') ? strtolower(preg_replace('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/iD', '#$1$1$2$2$3$3', $value)) : $value,
			'if'    => $value === '1' ? '1' : '0',
			default => $value,
		};
	}
}
