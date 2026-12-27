<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Cache\Type;

use Friendica\Core\Cache\Type\ArrayCache;
use Friendica\Core\Cache\Type\ProfilerCacheDecorator;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Test\MemoryCacheTestCase;
use Friendica\Util\Profiler;

class ProfilerCacheDecoratorTest extends MemoryCacheTestCase
{
	protected function getInstance()
	{
		$reads  = [['system', 'profiler'], ['rendertime', 'callstack']];
		$config = $this->createMock(IManageConfigValues::class);
		$config->expects(self::exactly(2))->method('get')->willReturnCallback(
			function (string $cat, string $key) use (&$reads): bool {
				if ([$cat, $key] !== array_shift($reads)) {
					self::fail('Unexpected call');
				}

				return false;
			},
		);

		$this->cache = new ProfilerCacheDecorator(new ArrayCache('localhost'), new Profiler($config));
		return $this->cache;
	}

	protected function tearDown(): void
	{
		$this->cache->clear(false);
		parent::tearDown();
	}

	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testTTL(): void
	{
		// Array Cache doesn't support TTL
		self::markTestSkipped("Array Cache doesn't support TTL");
	}

	public function testGetStats(): void
	{
		self::assertEmpty($this->cache->getStats());
	}

	public function testGetName(): void
	{
		self::assertStringEndsWith(' (with profiler)', $this->instance->getName());
	}
}
