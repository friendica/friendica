<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database\Platform;

use Friendica\Database\Platform\MySqlPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MySqlPlatformTest extends TestCase
{
	/**
	 * @return array<string, array{string, int, bool, bool}>
	 */
	public static function dataErrors(): array
	{
		return [
			'deadlock'          => ['40001', 1213, true, false],
			'server gone away'  => ['HY000', 2006, false, true],
			'lock wait timeout' => ['HY000', 1205, false, false],
			'duplicate entry'   => ['23000', 1062, false, false],
			'no error'          => ['', 0, false, false],
		];
	}

	#[DataProvider('dataErrors')]
	public function testErrorClassification(string $sqlState, int $errorCode, bool $deadlock, bool $connectionLost): void
	{
		$platform = new MySqlPlatform();

		self::assertSame($deadlock, $platform->isDeadlock($sqlState, $errorCode));
		self::assertSame($connectionLost, $platform->isConnectionLost($sqlState, $errorCode));
	}

	public function testGroupConcatLimitsTheValuesAndReplacesTheSeparator(): void
	{
		self::assertSame(
			"GROUP_CONCAT(REPLACE(`name`, '|', ' ') SEPARATOR '|' LIMIT 50)",
			(new MySqlPlatform())->buildGroupConcat('`name`', '|', 50),
		);
	}

	public function testFulltextConditionUsesTheBooleanMode(): void
	{
		self::assertSame(
			['MATCH (`searchtext`) AGAINST (? IN BOOLEAN MODE)', '+friendica -spam'],
			(new MySqlPlatform())->buildFulltextCondition('searchtext', '+friendica -spam'),
		);
	}
}
