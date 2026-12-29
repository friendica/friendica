<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon\Accounts;

use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Module\Api\Mastodon\Accounts\VerifyCredentials;
use Friendica\Security\BasicAuth;
use Friendica\Security\OAuth;
use Friendica\Test\ApiTestCase;
use Friendica\Test\Util\AuthTestConfig;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class VerifyCredentialsTest extends ApiTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->resetAuthStatics();
	}

	protected function tearDown(): void
	{
		$this->resetAuthStatics();

		parent::tearDown();
	}

	public function testApiAccountVerifyCredentials(): void
	{
		$module = $this->createModule();

		$request = new ServerRequest('GET', 'https://friendica.local/api/v1/accounts/verify_credentials');

		$response = $module->handleRequest($request);

		self::assertEquals(200, $response->getStatusCode());

		$json = $this->toJson($response);

		self::assertEquals(3048, $json->id);
		self::assertIsArray($json->emojis);
		self::assertIsArray($json->fields);
	}

	public function testApiAccountVerifyCredentialsWithoutAuthenticatedUser(): void
	{
		AuthTestConfig::$authenticated = false;

		$module = $this->createModule();

		$request = new ServerRequest('GET', 'https://friendica.local/api/v1/accounts/verify_credentials');

		try {
			$module->handleRequest($request);
			self::fail('Expected EarlyExitException');
		} catch (EarlyExitException $e) { // @phpstan-ignore catch.neverThrown
			self::assertEquals(401, $e->getResponse()->getStatusCode());

			$json = $this->toJson($e->getResponse());

			self::assertObjectHasProperty('error', $json);
		}
	}

	/**
	 * @return array<string, array{string, int, int}>
	 */
	public static function tokenScopes(): array
	{
		return [
			'profile'         => ['profile', 200, 0],
			'read'            => ['read', 200, 1042],
			'write + profile' => ['write profile', 200, 1042],
			'write'           => ['write', 403, 1042],
			'follow'          => ['follow', 403, 1042],
			'push'            => ['push', 403, 1042],
		];
	}

	/**
	 * @param int $uid User that is identified by the token in the other endpoints
	 */
	#[DataProvider('tokenScopes')]
	public function testApiAccountVerifyCredentialsWithToken(string $scopes, int $status, int $uid): void
	{
		AuthTestConfig::$authenticated = false;
		$this->useToken($scopes);

		$module = $this->createModule();

		try {
			$response = $module->handleRequest(new ServerRequest('GET', 'https://friendica.local/api/v1/accounts/verify_credentials'));
		} catch (EarlyExitException $e) {
			$response = $e->getResponse();
		}

		self::assertSame($status, $response->getStatusCode());
		if ($status === 200) {
			self::assertEquals(3048, $this->toJson($response)->id);
		}

		self::assertSame($uid, VerifyCredentials::getCurrentUserID());
	}

	public function testProfileTokenIsNotUsedForBasicAuth(): void
	{
		AuthTestConfig::$authenticated = true;
		$this->useToken('profile');

		self::assertSame(0, VerifyCredentials::getCurrentUserID());
	}

	public function testProfileTokenDoesNotGrantRead(): void
	{
		AuthTestConfig::$authenticated = false;
		$this->useToken('profile');

		try {
			$this->createModule()->checkAllowedScope(VerifyCredentials::SCOPE_READ);
			self::fail('Expected EarlyExitException');
		} catch (EarlyExitException $e) {
			self::assertSame(403, $e->getResponse()->getStatusCode());
		}
	}

	private function useToken(string $scopes): void
	{
		DI::dba()->insert('application', [
			'client_id'     => 'testclientid',
			'client_secret' => 'testclientsecret',
			'name'          => 'Test application',
			'redirect_uri'  => 'urn:ietf:wg:oauth:2.0:oob',
			'scopes'        => $scopes,
		] + OAuth::getScopeFlags($scopes));

		$application = DI::dba()->selectFirst('application', [], ['client_id' => 'testclientid']);
		$token       = OAuth::createTokenForUser($application, 1042, $scopes);

		// Avoid scheduling worker tasks during the OAuth token lookup
		DI::pConfig()->set(1042, 'suggestion', 'last_update', time());

		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $token['access_token'];
	}

	private function resetAuthStatics(): void
	{
		unset($_SERVER['HTTP_AUTHORIZATION']);

		BasicAuth::setCurrentUserID();

		(new \ReflectionProperty(OAuth::class, 'current_token'))->setValue(null, []);
		(new \ReflectionProperty(OAuth::class, 'current_user_id'))->setValue(null, 0);
	}

	private function createModule(): VerifyCredentials
	{
		return new VerifyCredentials(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), []);
	}
}
