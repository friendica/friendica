<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Model\Post;

use Friendica\Model\Item;
use Friendica\Model\Post\Delayed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DelayedTest extends TestCase
{
	/**
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function dataIsEditable(): array
	{
		$composer = [
			'item'        => ['gravity' => Item::GRAVITY_PARENT],
			'unprepared'  => Delayed::PREPARED_NO_HOOK,
			'attachments' => [],
			'taglist'     => [],
		];

		return [
			'composer post'      => [$composer, true],
			'api or feed post'   => [array_merge($composer, ['unprepared' => Delayed::PREPARED]), false],
			'comment'            => [array_merge($composer, ['item' => ['gravity' => Item::GRAVITY_COMMENT]]), false],
			'missing gravity'    => [array_merge($composer, ['item' => []]), false],
			'with attachments'   => [array_merge($composer, ['attachments' => [['url' => 'https://example.org/a.jpg']]]), false],
			'with separate tags' => [array_merge($composer, ['taglist' => ['friendica']]), false],
			'group editor post'  => [array_merge($composer, ['item' => ['gravity' => Item::GRAVITY_PARENT, 'audience' => 'https://example.org/group']]), false],
		];
	}

	#[DataProvider('dataIsEditable')]
	public function testIsEditable(array $parameters, bool $expected): void
	{
		self::assertSame($expected, Delayed::isEditable($parameters));
	}
}
