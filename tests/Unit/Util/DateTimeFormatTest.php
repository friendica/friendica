<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Util;

use Friendica\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DateTimeFormatTest extends TestCase
{
	public static function dataDuration(): array
	{
		return [
			'empty'             => ['', null],
			'invalid'           => ['3361', null],
			'seconds'           => ['PT3361S', 3361],
			'fractional'        => ['PT12.6S', 13],
			'minutes'           => ['PT3M34S', 214],
			'hours and minutes' => ['PT1H2M3S', 3723],
			'days'              => ['P1DT1S', 86401],
			'zero'              => ['PT0S', null],
			'largest value'     => ['PT4294967295S', 4294967295],
			'too long'          => ['PT4294967296S', null],
			'overflow'          => ['P99999999999999999999D', null],
		];
	}

	#[DataProvider('dataDuration')]
	public function testParseDuration(string $duration, ?int $expected): void
	{
		self::assertSame($expected, DateTimeFormat::parseDuration($duration));
	}
}
