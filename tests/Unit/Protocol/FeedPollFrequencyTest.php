<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol;

use Friendica\Protocol\Feed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeedPollFrequencyTest extends TestCase
{
	public static function dataSecondShortestInterval(): array
	{
		return [
			'empty' => [
				'dates'    => [],
				'expected' => 0,
			],
			'single date' => [
				'dates'    => ['2026-12-18 05:00:00'],
				'expected' => 0,
			],
			'duplicate dates' => [
				'dates'    => ['2026-12-18 05:00:00', '2026-12-18 05:00:00'],
				'expected' => 0,
			],
			'single interval' => [
				'dates'    => ['2026-12-18 05:00:00', '2026-12-18 00:30:00'],
				'expected' => 0,
			],
			'unsorted dates' => [
				'dates'    => ['2026-12-17 08:00:00', '2026-12-18 05:00:00', '2026-12-17 06:00:00', '2026-12-17 10:30:00'],
				'expected' => 9000,
			],
			'feed entry that is stored already' => [
				'dates'    => ['2026-12-18 05:00:00', '2026-12-18 05:00:00', '2026-12-18 00:30:00', '2026-12-17 07:00:00', '2026-12-17 06:00:00'],
				'expected' => 16200,
			],
			'repeated short interval' => [
				'dates'    => ['2026-12-16 07:00:00', '2026-12-16 08:00:00', '2026-12-17 07:00:00', '2026-12-17 08:00:00'],
				'expected' => 3600,
			],
			'single short interval is ignored' => [
				'dates'    => ['2026-12-01 10:00:00', '2026-12-08 10:00:00', '2026-12-15 10:00:00', '2026-12-15 10:20:00'],
				'expected' => 604800,
			],
			'invalid date is ignored' => [
				'dates'    => ['invalid', '2026-12-18 05:00:00', '2026-12-18 00:30:00', '2026-12-17 20:00:00'],
				'expected' => 16200,
			],
		];
	}

	#[DataProvider('dataSecondShortestInterval')]
	public function testGetSecondShortestInterval(array $dates, int $expected): void
	{
		self::assertSame($expected, Feed::getSecondShortestInterval($dates));
	}

	public static function dataPriorityByInterval(): array
	{
		return [
			'some minutes'       => ['interval' => 300, 'expected' => 3],
			'one hour'           => ['interval' => 3600, 'expected' => 3],
			'more than one hour' => ['interval' => 3601, 'expected' => 4],
			'two hours'          => ['interval' => 7200, 'expected' => 4],
			'three hours'        => ['interval' => 10800, 'expected' => 5],
			'six hours'          => ['interval' => 21600, 'expected' => 6],
			'twelve hours'       => ['interval' => 43200, 'expected' => 7],
			'one day'            => ['interval' => 86400, 'expected' => 8],
			'one week'           => ['interval' => 604800, 'expected' => 8],
		];
	}

	#[DataProvider('dataPriorityByInterval')]
	public function testGetPriorityByInterval(int $interval, int $expected): void
	{
		self::assertSame($expected, Feed::getPriorityByInterval($interval));
	}
}
