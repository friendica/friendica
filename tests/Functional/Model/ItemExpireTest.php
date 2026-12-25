<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;

class ItemExpireTest extends FixtureTestCase
{
	private const UID = 1042;

	public static function dataNetworkOnly(): array
	{
		return [
			'own and foreign posts' => [false, 2],
			'only foreign posts'    => [true, 1],
		];
	}

	#[DataProvider('dataNetworkOnly')]
	public function testExpire(bool $networkOnly, int $expected): void
	{
		$posts = DBA::selectToArray('post-user-view', ['id'], ['uid' => self::UID, 'gravity' => Item::GRAVITY_PARENT, 'deleted' => false], ['limit' => 2, 'order' => ['id']]);
		self::assertCount(2, $posts);

		DBA::delete('post-category', ['uid' => self::UID]);
		DBA::update('post-user', ['received' => DateTimeFormat::utcNow()], ['uid' => self::UID]);
		DBA::update('post-user', ['received' => '2020-01-01 00:00:00', 'wall' => true], ['id' => $posts[0]['id']]);
		DBA::update('post-user', ['received' => '2020-01-01 00:00:00', 'wall' => false], ['id' => $posts[1]['id']]);
		DI::pConfig()->set(self::UID, 'expire', 'network_only', $networkOnly);

		self::assertSame($expected, Item::expire(self::UID, 1000));
	}
}
