<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Addon;

use Dice\Dice;
use Friendica\Base\Addon\LegacyClassNames;
use Friendica\Base\App\BaseURL;
use Friendica\Domain\Media\Photo;
use Friendica\Domain\Post\Item;
use PHPUnit\Framework\TestCase;

class LegacyClassNamesTest extends TestCase
{
	private const MAP_FILE = __DIR__ . '/../../../../static/legacy-class-map.php';

	public function testEveryNewNameExists(): void
	{
		$missing = [];
		foreach (require self::MAP_FILE as $old => $new) {
			if (!class_exists($new) && !interface_exists($new) && !trait_exists($new)) {
				$missing[] = $old . ' => ' . $new;
			}
		}

		$this->assertSame([], $missing);
	}

	public function testToCurrentIgnoresCaseAndLeadingBackslash(): void
	{
		$this->assertSame(Item::class, LegacyClassNames::toCurrent('\\friendica\\model\\item'));
		$this->assertSame('Friendica\\Not\\Moved', LegacyClassNames::toCurrent('Friendica\\Not\\Moved'));
	}

	public function testTranslateRuleTranslatesEveryClassReference(): void
	{
		$rule = [
			'instanceOf'     => 'Friendica\\Model\\Item',
			'shareInstances' => ['Friendica\\App\\BaseURL'],
			'substitutions'  => [
				'Friendica\\Model\\Photo' => [Dice::INSTANCE => 'Friendica\\App\\BaseURL'],
			],
			'constructParams' => [[Dice::INSTANCE => 'Friendica\\App\\BaseURL'], 'Friendica\\App\\BaseURL'],
			'call'            => [['set', [[Dice::INSTANCE => 'Friendica\\Model\\Item']]]],
		];

		$this->assertSame([
			'instanceOf'     => Item::class,
			'shareInstances' => [BaseURL::class],
			'substitutions'  => [
				Photo::class => [Dice::INSTANCE => BaseURL::class],
			],
			// Plain strings in arguments are values, not class names.
			'constructParams' => [[Dice::INSTANCE => BaseURL::class], 'Friendica\\App\\BaseURL'],
			'call'            => [['set', [[Dice::INSTANCE => Item::class]]]],
		], LegacyClassNames::translateRule($rule));
	}
}
