<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Base\Addon;

/**
 * Translates class names from before the tier namespaces in addon configuration files.
 *
 * Dice compares rule keys as strings, so the class aliases don't help there.
 * Remove it together with static/legacy-class-map.php.
 */
final class LegacyClassNames
{
	private const MAP_FILE = __DIR__ . '/../../../static/legacy-class-map.php';

	// Dice marks a class name inside rule arguments with this key.
	private const DICE_INSTANCE = 'Dice::INSTANCE';

	/** @var array<string, string>|null Lower case old name => new name */
	private static ?array $map = null;

	/**
	 * Returns the current name of a class, or the given name if it didn't move.
	 * Case-insensitive like PHP class names and Dice rule keys.
	 */
	public static function toCurrent(string $class): string
	{
		self::$map ??= array_change_key_case(require self::MAP_FILE);

		return self::$map[strtolower(ltrim($class, '\\'))] ?? $class;
	}

	/**
	 * Translates the class names in a Dice rule.
	 * Covers `instanceOf`, `shareInstances`, the keys and values of `substitutions` and `Dice::INSTANCE` references in arguments.
	 */
	public static function translateRule(array $rule): array
	{
		if (is_string($rule['instanceOf'] ?? null)) {
			$rule['instanceOf'] = self::toCurrent($rule['instanceOf']);
		}

		if (is_array($rule['shareInstances'] ?? null)) {
			$rule['shareInstances'] = array_map(fn ($class): mixed => is_string($class) ? self::toCurrent($class) : $class, $rule['shareInstances']);
		}

		if (is_array($rule['substitutions'] ?? null)) {
			$substitutions = [];
			foreach ($rule['substitutions'] as $class => $substitution) {
				$substitutions[self::toCurrent((string) $class)] = is_string($substitution) ? self::toCurrent($substitution) : self::translateInstances($substitution);
			}
			$rule['substitutions'] = $substitutions;
		}

		foreach (['constructParams', 'call'] as $key) {
			if (is_array($rule[$key] ?? null)) {
				$rule[$key] = self::translateInstances($rule[$key]);
			}
		}

		return $rule;
	}

	/**
	 * Translates the class names of `Dice::INSTANCE` references at any depth.
	 */
	private static function translateInstances(mixed $value): mixed
	{
		if (!is_array($value)) {
			return $value;
		}

		foreach ($value as $key => $item) {
			$value[$key] = ($key === self::DICE_INSTANCE && is_string($item)) ? self::toCurrent($item) : self::translateInstances($item);
		}

		return $value;
	}
}
