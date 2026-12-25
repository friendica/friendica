<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Protocol;

use Friendica\Base\Activity\Activity;
use Friendica\Base\Activity\ActivityNamespace;
use Friendica\Test\MockedTestCase;
use Friendica\Base\Activity\ObjectType;

class ActivityTest extends MockedTestCase
{
	public static function dataMatch()
	{
		return [
			'empty' => [
				'haystack' => '',
				'needle'   => '',
				'assert'   => true,
			],
			'simple' => [
				'haystack' => ObjectType::TAGTERM,
				'needle'   => ObjectType::TAGTERM,
				'assert'   => true,
			],
			'withNamespace' => [
				'haystack' => 'tagterm',
				'needle'   => ActivityNamespace::ACTIVITY_SCHEMA . ObjectType::TAGTERM,
				'assert'   => true,
			],
			'invalidSimple' => [
				'haystack' => 'tagterm',
				'needle'   => '',
				'assert'   => false,
			],
			'invalidWithOutNamespace' => [
				'haystack' => 'tagterm',
				'needle'   => ObjectType::TAGTERM,
				'assert'   => false,
			],
			'withSubPath' => [
				'haystack' => 'tagterm',
				'needle'   => ActivityNamespace::ACTIVITY_SCHEMA . '/bla/' . ObjectType::TAGTERM,
				'assert'   => true,
			],
		];
	}

	/**
	 * Test the different, possible matchings
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataMatch')]
	public function testMatch(string $haystack, string $needle, bool $assert): void
	{
		$activity = new Activity();

		self::assertEquals($assert, $activity->match($haystack, $needle));
	}

	public function testIsHidden(): void
	{
		$activity = new Activity();

		self::assertTrue($activity->isHidden(Activity::LIKE));
		self::assertFalse($activity->isHidden(ObjectType::BOOKMARK));
	}
}
