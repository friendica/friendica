<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Cache\Type;

use Friendica\Core\Cache\Type\AbstractCache;
use Friendica\Core\Cache\Type\DatabaseCache;
use Friendica\Core\Cache\Type\MemcacheCache;
use Friendica\Core\Cache\Type\MemcachedCache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The key conversion only, so no backend is needed.
 */
class CacheKeyTest extends TestCase
{
	private const HOST = 'friendica.local';

	/**
	 * @return array<string, array{class-string<AbstractCache>, string, int}>
	 */
	public static function dataDrivers(): array
	{
		return [
			'memcache'  => [MemcacheCache::class, self::HOST . ':', 250],
			'memcached' => [MemcachedCache::class, self::HOST . ':', 250],
			'database'  => [DatabaseCache::class, '', 255],
		];
	}

	/**
	 * @param class-string<AbstractCache> $class
	 */
	private function getCacheKey(string $class, string $key): string
	{
		$cache = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(AbstractCache::class, 'hostName'))->setValue($cache, self::HOST);

		return (new \ReflectionMethod($class, 'getCacheKey'))->invoke($cache, $key);
	}

	/**
	 * @param class-string<AbstractCache> $class
	 */
	#[DataProvider('dataDrivers')]
	public function testKeyWithMaximumLengthIsUnchanged(string $class, string $prefix, int $maxLength): void
	{
		$key = str_repeat('a', $maxLength - strlen($prefix));

		self::assertSame($prefix . $key, $this->getCacheKey($class, $key));
	}

	/**
	 * @param class-string<AbstractCache> $class
	 */
	#[DataProvider('dataDrivers')]
	public function testOverlongKeyIsShortened(string $class, string $prefix, int $maxLength): void
	{
		$key      = 'clean:' . str_repeat('a', $maxLength);
		$cacheKey = $this->getCacheKey($class, $key);

		self::assertSame($maxLength, strlen($cacheKey));
		self::assertStringStartsWith($prefix . 'clean:', $cacheKey);
		self::assertNotSame($cacheKey, $this->getCacheKey($class, $key . 'b'));
		self::assertSame($cacheKey, $this->getCacheKey($class, substr($cacheKey, strlen($prefix))), 'A listed key has to lead to the same entry');
	}

	/**
	 * @param class-string<AbstractCache> $class
	 */
	#[DataProvider('dataDrivers')]
	public function testMultibyteCharactersAreNotSplit(string $class, string $prefix, int $maxLength): void
	{
		foreach (['', 'a'] as $offset) {
			$cacheKey = $this->getCacheKey($class, $offset . str_repeat('ä', $maxLength));

			self::assertLessThanOrEqual($maxLength, strlen($cacheKey));
			self::assertTrue(mb_check_encoding($cacheKey, 'UTF-8'));
		}
	}

	public function testMemcacheKeysContainNoWhitespaceAndControlCharacters(): void
	{
		foreach ([MemcacheCache::class, MemcachedCache::class] as $class) {
			self::assertSame(self::HOST . ':a_b_c_d_e', $this->getCacheKey($class, "a b\nc\td\x7Fe"));
		}
	}
}
