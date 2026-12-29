<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Security;

use Friendica\Security\OAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OAuthTest extends TestCase
{
	/**
	 * @return array<string, array{string, string[], array<string, bool>}>
	 */
	public static function requestedScopes(): array
	{
		return [
			'top level'      => ['read write follow push', ['read', 'write', 'follow', 'push'], ['read' => true, 'write' => true, 'follow' => true, 'push' => true]],
			'granular'       => ['write:follows', ['write:follows'], ['read' => false, 'write' => true, 'follow' => false, 'push' => false]],
			'unknown prefix' => ['admin:read', [], ['read' => false, 'write' => false, 'follow' => false, 'push' => false]],
			'unknown scope'  => ['read profile', ['read'], ['read' => true, 'write' => false, 'follow' => false, 'push' => false]],
			'substring'      => ['readwrite', [], ['read' => false, 'write' => false, 'follow' => false, 'push' => false]],
			'whitespace'     => ["  read\twrite\n", ['read', 'write'], ['read' => true, 'write' => true, 'follow' => false, 'push' => false]],
			'duplicates'     => ['read read', ['read'], ['read' => true, 'write' => false, 'follow' => false, 'push' => false]],
			'empty'          => ['', [], ['read' => false, 'write' => false, 'follow' => false, 'push' => false]],
		];
	}

	/**
	 * @param string[]            $scopes
	 * @param array<string, bool> $flags
	 */
	#[DataProvider('requestedScopes')]
	public function testScopesAreParsed(string $requested, array $scopes, array $flags): void
	{
		self::assertSame($scopes, OAuth::parseScopes($requested));
		self::assertSame($flags, OAuth::getScopeFlags($requested));
	}

	public function testAuthorizeQueryContainsOnlyTheKnownParameters(): void
	{
		$request = ['state' => 'x y', 'scope' => 'read', 'force_login' => 'true', 'redirect_uri' => '', 'client_id' => ['array'], 'response_type' => 'code'];

		self::assertSame('response_type=code&scope=read&state=x+y', OAuth::getAuthorizeQuery($request));
	}
}
