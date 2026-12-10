<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Object\Api\Mastodon;

use Friendica\Delivery\Api\Object\Mastodon\Application;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ApplicationTest extends TestCase
{
	/**
	 * @return array<string, array{string, string[]}>
	 */
	public static function storedRedirectUris(): array
	{
		return [
			'single'             => ['https://a.example/cb', ['https://a.example/cb']],
			'space separated'    => ['https://a.example/cb urn:ietf:wg:oauth:2.0:oob', ['https://a.example/cb', 'urn:ietf:wg:oauth:2.0:oob']],
			'newline separated'  => ["https://a.example/cb\r\nhttps://b.example/cb", ['https://a.example/cb', 'https://b.example/cb']],
			'empty entries'      => ['  https://a.example/cb   ', ['https://a.example/cb']],
			'trailing separator' => ['https://a.example/cb ', ['https://a.example/cb']],
			'empty'              => ['', []],
		];
	}

	/**
	 * @param string[] $expected
	 */
	#[DataProvider('storedRedirectUris')]
	public function testRedirectUrisAreSplit(string $stored, array $expected): void
	{
		$application = (new Application('Test', 'id', 'secret', 1, $stored))->toArray();

		self::assertSame($expected, $application['redirect_uris']);
		self::assertSame(implode("\n", $expected), $application['redirect_uri']);
	}

	public function testRedirectUrisAreOmittedWithoutId(): void
	{
		$application = (new Application('Test'))->toArray();

		self::assertArrayNotHasKey('redirect_uris', $application);
		self::assertArrayNotHasKey('redirect_uri', $application);
	}
}
