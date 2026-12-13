<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content;

use Friendica\Content\VideoManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class VideoManagerTest extends TestCase
{
	public static function dataFormatDuration(): array
	{
		return [
			'zero'           => [0, '0:00'],
			'seconds'        => [9, '0:09'],
			'minutes'        => [2349, '39:09'],
			'below one hour' => [3599, '59:59'],
			'one hour'       => [3600, '1:00:00'],
			'hours'          => [3723, '1:02:03'],
			'many hours'     => [360000, '100:00:00'],
		];
	}

	#[DataProvider('dataFormatDuration')]
	public function testFormatDuration(int $seconds, string $expected): void
	{
		$manager = (new ReflectionClass(VideoManager::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod(VideoManager::class, 'formatDuration');

		self::assertSame($expected, $method->invoke($manager, $seconds));
	}
}
