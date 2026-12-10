<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\DI;
use Friendica\Domain\Post\Event;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class EventListTest extends FixtureTestCase
{
	public static function ignoreProvider(): array
	{
		return [
			'only shown events'   => [false, ['shown']],
			'only ignored events' => [true, ['ignored']],
			'all events'          => [null, ['ignored', 'shown']],
		];
	}

	#[DataProvider('ignoreProvider')]
	public function testListIsFilteredByIgnoreFlag(?bool $ignore, array $expected): void
	{
		// The owner sees all own events
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', 1042);

		foreach (['shown' => false, 'ignored' => true] as $summary => $ignored) {
			DI::dba()->insert('event', ['uid' => 1042, 'summary' => $summary, 'ignore' => $ignored, 'start' => '2026-01-10 10:00:00', 'finish' => '2026-01-10 11:00:00']);
		}

		$events = Event::getListByDate(1042, '2026-01-01 00:00:00', '2026-01-31 23:59:59', $ignore);

		self::assertEqualsCanonicalizing($expected, array_column($events, 'summary'));
	}
}
