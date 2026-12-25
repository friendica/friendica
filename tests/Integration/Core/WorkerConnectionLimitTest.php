<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Core;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Queue\Worker;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

/**
 * The worker reads the connection limits from the database server
 */
final class WorkerConnectionLimitTest extends FixtureTestCase
{
	/**
	 * @return array<string, array{int, int, bool}>
	 */
	public static function dataLimits(): array
	{
		return [
			'configured limit reached'       => [1, 0, true],
			'server limits far from reached' => [0, 100, false],
		];
	}

	#[DataProvider('dataLimits')]
	public function testMaxConnectionsReached(int $maxConnections, int $level, bool $expected): void
	{
		$config = $this->dice->create(IManageConfigValues::class);
		$config->set('system', 'max_connections', $maxConnections);
		$config->set('system', 'max_connections_level', $level);

		self::assertSame($expected, (new ReflectionMethod(Worker::class, 'maxConnectionsReached'))->invoke(null));
	}
}
