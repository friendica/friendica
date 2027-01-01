<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Model;

use Friendica\Database\DBA;
use Friendica\Model\GServer;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\UriInterface;

class GServerTest extends TestCase
{
	private const NOW = '2026-11-14 00:00:00';

	public static function dataAbandoned(): array
	{
		return [
			'dead for seven years' => [
				'created'      => '2019-12-10 15:10:22',
				'last_contact' => '2019-12-19 14:33:11',
				'days'         => 365,
				'expected'     => true,
			],
			'never reached, created long ago' => [
				'created'      => '2019-12-10 15:10:22',
				'last_contact' => DBA::NULL_DATETIME,
				'days'         => 365,
				'expected'     => true,
			],
			'last contact within the limit' => [
				'created'      => '2019-12-10 15:10:22',
				'last_contact' => '2026-06-01 00:00:00',
				'days'         => 365,
				'expected'     => false,
			],
			'never reached, created recently' => [
				'created'      => '2026-11-01 00:00:00',
				'last_contact' => DBA::NULL_DATETIME,
				'days'         => 365,
				'expected'     => false,
			],
			'limit disabled' => [
				'created'      => '2019-12-10 15:10:22',
				'last_contact' => '2019-12-19 14:33:11',
				'days'         => 0,
				'expected'     => false,
			],
		];
	}

	/**
	 * A server that has not answered for longer than the limit must no longer be polled by the cron.
	 */
	#[DataProvider('dataAbandoned')]
	public function testIsAbandoned(string $created, string $last_contact, int $days, bool $expected): void
	{
		$this->assertSame($expected, GServer::isAbandoned($created, $last_contact, $days, self::NOW));
	}

	public static function dataCleanUri(): array
	{
		return [
			'full-monty' => [
				'expected' => new Uri('https://example.com/path'),
				'dirtyUri' => new Uri('https://user:password@example.com/path?query=string#fragment'),
			],
			'index.php' => [
				'expected' => new Uri('https://example.com'),
				'dirtyUri' => new Uri('https://example.com/index.php'),
			],
			'index.php-2' => [
				'expected' => new Uri('https://example.com/path/to/resource'),
				'dirtyUri' => new Uri('https://example.com/index.php/path/to/resource'),
			],
			'index.php-path' => [
				'expected' => new Uri('https://example.com/path/to'),
				'dirtyUri' => new Uri('https://example.com/path/to/index.php'),
			],
			'index.php-path-2' => [
				'expected' => new Uri('https://example.com/path/to/path/to/resource'),
				'dirtyUri' => new Uri('https://example.com/path/to/index.php/path/to/resource'),
			],
			'index.php-slash' => [
				'expected' => new Uri('https://example.com'),
				'dirtyUri' => new Uri('https://example.com/index.php/'),
			],
			'index.php-slash-2' => [
				'expected' => new Uri('https://example.com/path/to/resource'),
				'dirtyUri' => new Uri('https://example.com/index.php/path/to/resource/'),
			],
		];
	}

	/**
	 *
	 * @param UriInterface $expected
	 * @param UriInterface $dirtyUri
	 * @return void
	 * @throws \Exception
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataCleanUri')]
	public function testCleanUri(UriInterface $expected, UriInterface $dirtyUri): void
	{
		$this->assertEquals($expected, GServer::cleanUri($dirtyUri));
	}
}
