<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model;

use Friendica\Database\DBA;
use Friendica\Model\GServer;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class GServerDomainPatternTest extends FixtureTestCase
{
	/**
	 * @return array<string, array{string, string[]}>
	 */
	public static function dataPatterns(): array
	{
		return [
			'exact domain'            => ['pattern.example', ['http://pattern.example', 'http://pattern.example/friendica']],
			'subdomains'              => ['*.pattern.example', ['http://a.pattern.example', 'http://bb.pattern.example/social']],
			'single character'        => ['?.pattern.example', ['http://a.pattern.example']],
			'path is not matched'     => ['*friendica', []],
			'path does not add a dot' => ['other.example*path.example', []],
			'underscore is literal'   => ['a_pattern.example', []],
		];
	}

	/**
	 * @param string[] $expected
	 */
	#[DataProvider('dataPatterns')]
	public function testListsServersByTheirDomain(string $pattern, array $expected): void
	{
		foreach ([
			'http://pattern.example',
			'http://pattern.example/friendica',
			'http://a.pattern.example',
			'http://bb.pattern.example/social',
			'http://other.example/path.example',
		] as $nurl) {
			DBA::insert('gserver', ['url' => $nurl, 'nurl' => $nurl, 'failed' => false]);
		}
		DBA::insert('gserver', ['url' => 'http://failed.pattern.example', 'nurl' => 'http://failed.pattern.example', 'failed' => true]);

		self::assertEqualsCanonicalizing($expected, array_column(GServer::listByDomainPattern($pattern), 'nurl'));
	}

	public function testCountsTheContactsOfAServer(): void
	{
		DBA::insert('gserver', ['url' => 'http://pattern.example', 'nurl' => 'http://pattern.example', 'failed' => false]);
		$gsid = DBA::lastInsertId();
		foreach (['a', 'b'] as $nick) {
			DBA::insert('contact', ['uid' => 0, 'url' => 'http://pattern.example/' . $nick, 'nurl' => 'http://pattern.example/' . $nick, 'gsid' => $gsid]);
		}

		self::assertSame([2], array_map(intval(...), array_column(GServer::listByDomainPattern('pattern.example'), 'contacts')));
	}
}
