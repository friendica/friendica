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
			'unknown scope'  => ['read admin', ['read'], ['read' => true, 'write' => false, 'follow' => false, 'push' => false]],
			'profile'        => ['profile', ['profile'], ['read' => false, 'write' => false, 'follow' => false, 'push' => false]],
			'profile + read' => ['read profile', ['read', 'profile'], ['read' => true, 'write' => false, 'follow' => false, 'push' => false]],
			'profile:'       => ['profile:read', [], ['read' => false, 'write' => false, 'follow' => false, 'push' => false]],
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

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function profileScopes(): array
	{
		return [
			'only profile'     => ['profile', true],
			'with other scope' => ['write profile', true],
			'upper case'       => ['Profile', true],
			'read'             => ['read', false],
			'granular'         => ['profile:read', false],
			'substring'        => ['profiles', false],
			'empty'            => ['', false],
		];
	}

	#[DataProvider('profileScopes')]
	public function testProfileScopeIsDetected(string $scope, bool $expected): void
	{
		self::assertSame($expected, OAuth::hasProfileScope($scope));
	}

	/**
	 * @return array<string, array{array<string, mixed>, string, bool}>
	 */
	public static function recordScopes(): array
	{
		$profile = ['scopes' => 'profile', 'read' => 0, 'write' => 0, 'follow' => 0, 'push' => 0];
		$read    = ['scopes' => 'read', 'read' => 1, 'write' => 0, 'follow' => 0, 'push' => 0];
		$write   = ['scopes' => 'write', 'read' => 0, 'write' => 1, 'follow' => 0, 'push' => 0];
		$unset   = ['scopes' => null, 'read' => null, 'write' => null, 'follow' => null, 'push' => null];

		return [
			'profile for profile'      => [$profile, 'profile', true],
			'profile for read'         => [$profile, 'read', false],
			'profile for both'         => [$profile, 'profile read', false],
			'read for profile'         => [$read, 'profile', true],
			'read for both'            => [$read, 'read profile', true],
			'read for profile + write' => [$read, 'profile write', false],
			'write for profile'        => [$write, 'profile', false],
			'write for write'          => [$write, 'write', true],
			'nothing for profile'      => [$unset, 'profile', false],
		];
	}

	/**
	 * @param array<string, mixed> $record
	 */
	#[DataProvider('recordScopes')]
	public function testScopeIsGrantedByRecord(array $record, string $scope, bool $expected): void
	{
		self::assertSame($expected, OAuth::isScopeGranted($record, $scope));
	}
}
