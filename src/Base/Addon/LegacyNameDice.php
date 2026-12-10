<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Base\Addon;

use Dice\Dice;

/**
 * Dice that accepts the class names from before the tier namespaces.
 *
 * Dice keys rules and shared instances by the class name string, and reads constructor types as written.
 * Without this, an addon constructor with an old interface name fails and an old class name gets a second shared instance.
 * Remove it together with static/legacy-class-map.php.
 */
final class LegacyNameDice extends Dice
{
	/**
	 * Not only objects: a rule with `Dice::CHAIN_CALL` returns what the method returns.
	 */
	public function create(string $name, array $args = [], array $share = []): mixed
	{
		return parent::create(LegacyClassNames::toCurrent($name), $args, $share);
	}

	public function getRule(string $name): array
	{
		return parent::getRule(LegacyClassNames::toCurrent($name));
	}

	public function addRule(string $name, array $rule): Dice
	{
		return parent::addRule(LegacyClassNames::toCurrent($name), LegacyClassNames::translateRule($rule));
	}

	/**
	 * Takes rules as [name => rule], or the path of a JSON file like Dice.
	 */
	public function addRules($rules): Dice
	{
		if (is_array($rules)) {
			$translated = [];
			foreach ($rules as $name => $rule) {
				$translated[LegacyClassNames::toCurrent((string) $name)] = LegacyClassNames::translateRule($rule);
			}
			$rules = $translated;
		}

		return parent::addRules($rules);
	}
}
