<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Widget;

use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Widget\TagCloud;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Cache\Enum\Duration;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Database\Database;
use PHPUnit\Framework\TestCase;

class TagCloudTest extends TestCase
{
	private const UID = 42;

	public function testCachedTagsAreReturnedWithoutQuery(): void
	{
		$cached = [['friendica', 0.0, 1]];

		$cache = $this->createMock(ICanCache::class);
		$cache->expects(self::once())->method('get')->with('TagCloud:' . self::UID)->willReturn($cached);
		$cache->expects(self::never())->method('set');

		$database = $this->createMock(Database::class);
		$database->expects(self::never())->method('p');

		$tagCloud = new TagCloud($database, $cache, $this->createStub(BaseURL::class), $this->createStub(L10n::class));

		self::assertSame($cached, $tagCloud->getTags(self::UID));
	}

	public function testTagsAreCalculatedAndCachedOnMiss(): void
	{
		$rows = [
			['name' => 'Zebra', 'total' => 1],
			['name' => 'apple', 'total' => 100],
		];
		$expected = [['apple', log(100), 9.0], ['Zebra', 0.0, 1.0]];

		$cache = $this->createMock(ICanCache::class);
		$cache->method('get')->willReturn(null);
		$cache->expects(self::once())->method('set')->with('TagCloud:' . self::UID, $expected, Duration::WEEK);

		$database = $this->createMock(Database::class);
		$database->expects(self::once())->method('p')->willReturn(false);
		$database->method('toArray')->willReturn($rows);

		$tagCloud = new TagCloud($database, $cache, $this->createStub(BaseURL::class), $this->createStub(L10n::class));

		self::assertEquals($expected, $tagCloud->getTags(self::UID));
	}
}
