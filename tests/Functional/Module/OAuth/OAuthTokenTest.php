<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\OAuth;

use Friendica\App\Router;
use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\BaseApi;
use Friendica\Module\OAuth\Revoke;
use Friendica\Security\OAuth;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

final class OAuthTokenTest extends FixtureTestCase
{
	private const UID          = 1042; // Local user from api.fixture.php
	private const OTHER_UID    = 1043;
	private const REDIRECT_URI = 'https://client.example/callback';

	private array $application;

	protected function setUp(): void
	{
		parent::setUp();

		DI::dba()->insert('user', ['uid' => self::OTHER_UID, 'username' => 'Other user', 'nickname' => 'otheruser', 'guid' => '43', 'verified' => true]);

		$this->application = $this->createApplication('oauthclientid');
	}

	private function createApplication(string $client_id): array
	{
		DI::dba()->insert('application', [
			'client_id'     => $client_id,
			'client_secret' => 'secret',
			'name'          => 'OAuth test client',
			'redirect_uri'  => self::REDIRECT_URI,
			'scopes'        => 'read write',
			'read'          => true,
			'write'         => true,
			'follow'        => false,
			'push'          => false,
		]);
		return DI::dba()->selectFirst('application', [], ['client_id' => $client_id]);
	}

	/**
	 * @param class-string<BaseApi> $class
	 */
	private function post(string $class, array $body): ResponseInterface
	{
		$this->useHttpMethod(Router::POST);

		$response = new ApiResponse(DI::l10n(), DI::args(), DI::logger(), DI::baseUrl(), DI::twitterUser());
		$module   = new $class(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $response, []);

		try {
			return $module->handleRequest((new ServerRequest('POST', 'https://friendica.local/oauth'))->withParsedBody(array_merge([
				'client_id'     => $this->application['client_id'],
				'client_secret' => $this->application['client_secret'],
			], $body)));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}
	}

	private function existsToken(array $token): bool
	{
		return DI::dba()->exists('application-token', ['access_token' => $token['access_token']]);
	}

	public function testRevokeDeletesOnlyTheGivenToken(): void
	{
		$token             = OAuth::createTokenForUser($this->application, self::UID, 'read');
		$otherUser         = OAuth::createTokenForUser($this->application, self::OTHER_UID, 'read');
		$otherApplication  = OAuth::createTokenForUser($this->createApplication('otherclientid'), self::UID, 'read');
		$clientCredentials = OAuth::createTokenForUser($this->application, 0, '');

		self::assertSame(200, $this->post(Revoke::class, ['token' => $token['access_token']])->getStatusCode());

		self::assertFalse($this->existsToken($token));
		self::assertTrue($this->existsToken($otherUser));
		self::assertTrue($this->existsToken($otherApplication));
		self::assertTrue($this->existsToken($clientCredentials));
	}

	public function testUnknownTokenIsNotRevoked(): void
	{
		$token = OAuth::createTokenForUser($this->application, self::UID, 'read');

		self::assertSame(401, $this->post(Revoke::class, ['token' => 'unknown'])->getStatusCode());
		self::assertTrue($this->existsToken($token));
	}

	/**
	 * @return array<string, array{string, string, string, array<string, int>}>
	 */
	public static function dataScopes(): array
	{
		return [
			'fewer scopes'        => ['read write', 'read', 'read write', ['read' => 1, 'write' => 1, 'follow' => 0, 'push' => 0]],
			'granular scope'      => ['read write', 'write:follows', 'read write', ['read' => 1, 'write' => 1, 'follow' => 0, 'push' => 0]],
			'unknown scope'       => ['read write', 'unknown', 'read write', ['read' => 1, 'write' => 1, 'follow' => 0, 'push' => 0]],
			'more scopes'         => ['read', 'read write', 'read write', ['read' => 1, 'write' => 1, 'follow' => 0, 'push' => 0]],
			'other scope'         => ['read', 'write', 'write', ['read' => 0, 'write' => 1, 'follow' => 0, 'push' => 0]],
			'unregistered rights' => ['read write follow', 'read', 'read', ['read' => 1, 'write' => 0, 'follow' => 0, 'push' => 0]],
		];
	}

	/**
	 * @param array<string, int> $flags
	 */
	#[DataProvider('dataScopes')]
	public function testScopesOfAnExistingToken(string $existing, string $requested, string $scopes, array $flags): void
	{
		OAuth::createTokenForUser($this->application, self::UID, 'read');
		DI::dba()->update('application-token', array_merge(['scopes' => $existing], OAuth::getScopeFlags($existing)), ['application-id' => $this->application['id'], 'uid' => self::UID]);

		$token = OAuth::createTokenForUser($this->application, self::UID, $requested);

		self::assertSame($scopes, $token['scopes']);
		self::assertEquals($flags, array_intersect_key($token, $flags));
	}

	public function testUnregisteredRightOfAnOldTokenIsNotKept(): void
	{
		OAuth::createTokenForUser($this->application, self::UID, 'read');
		// Older versions also set the flag "follow" for the scope "write:follows"
		DI::dba()->update('application-token', ['scopes' => 'read write write:follows', 'write' => true, 'follow' => true], ['application-id' => $this->application['id'], 'uid' => self::UID]);

		$token = OAuth::createTokenForUser($this->application, self::UID, 'read');

		self::assertSame('read', $token['scopes']);
		self::assertEmpty($token['follow']);
	}
}
