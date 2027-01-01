<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content;

use Friendica\Content\GroupManager;
use Friendica\Core\Protocol;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class GroupManagerHostTest extends TestCase
{
	public static function dataHost(): array
	{
		return [
			'group'                => [Protocol::ACTIVITYPUB, 'https://social.example/groups/test', 'social.example'],
			'mailing list'         => [Protocol::MAIL, 'mailto:list@lists.example', 'lists.example'],
			'mail without address' => [Protocol::MAIL, 'mailto:list', ''],
			'empty url'            => [Protocol::ACTIVITYPUB, '', ''],
		];
	}

	#[DataProvider('dataHost')]
	public function testGetHost(string $network, string $url, string $expected): void
	{
		$manager = (new ReflectionClass(GroupManager::class))->newInstanceWithoutConstructor();

		self::assertSame($expected, $manager->getHost(['network' => $network, 'url' => $url]));
	}
}
