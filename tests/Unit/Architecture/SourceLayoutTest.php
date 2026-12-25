<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * The top-level folder of a class is its tier, the second level is its area.
 *
 * @see https://github.com/friendica/friendica/issues/15981
 */
class SourceLayoutTest extends TestCase
{
	private const TIERS = ['Base', 'Delivery', 'Domain', 'Feature'];

	/** The composition root, the only classes outside a tier. */
	private const BOOTSTRAP = ['App.php', 'Console.php', 'Container.php', 'DI.php', 'DiceContainer.php'];

	public function testSrcHoldsOnlyTiersAndBootstrap(): void
	{
		$entries = array_values(array_diff(scandir(__DIR__ . '/../../../src'), ['.', '..']));
		sort($entries);
		$expected = array_merge(self::TIERS, self::BOOTSTRAP);
		sort($expected);

		self::assertSame($expected, $entries);
	}

	public function testAreaNamesAreUniqueAcrossTiers(): void
	{
		$seen = [];
		foreach (self::TIERS as $tier) {
			foreach (glob(__DIR__ . '/../../../src/' . $tier . '/*', GLOB_ONLYDIR) as $area) {
				$seen[basename($area)][] = $tier;
			}
		}

		self::assertSame([], array_filter($seen, fn (array $tiers): bool => count($tiers) > 1));
	}
}
