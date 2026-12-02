<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\OAuth;

use Friendica\App\Router;
use Friendica\AppHelper;
use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\OAuth\Authorize;
use Friendica\Module\OAuth\Revoke;
use Friendica\Module\OAuth\Token;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\ResponseInterface;

final class OAuthFlowTest extends FixtureTestCase
{
	private const UID           = 1042; // Local user from api.fixture.php
	private const CLIENT_ID     = 'oauthclientid';
	private const CLIENT_SECRET = 'oauthclientsecret';
	private const REDIRECT_URI  = 'https://client.example/callback';

	private int $applicationId;

	protected function setUp(): void
	{
		parent::setUp();

		DI::dba()->insert('application', [
			'client_id'     => self::CLIENT_ID,
			'client_secret' => self::CLIENT_SECRET,
			'name'          => 'OAuth test client',
			'redirect_uri'  => self::REDIRECT_URI . ' urn:ietf:wg:oauth:2.0:oob',
			'scopes'        => 'read write',
			'read'          => true,
			'write'         => true,
			'follow'        => false,
			'push'          => false,
		]);
		$this->applicationId = DI::dba()->lastInsertId();

		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		DI::session()->clear();

		parent::tearDown();
	}

	private function login(): void
	{
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	private function createToken(string $scopes, string $code = 'existingcode', string $created_at = 'now'): void
	{
		DI::dba()->insert('application-token', [
			'application-id' => $this->applicationId,
			'uid'            => self::UID,
			'code'           => $code,
			'access_token'   => 'existingaccesstoken',
			'created_at'     => DateTimeFormat::utc($created_at),
			'scopes'         => $scopes,
			'read'           => str_contains($scopes, 'read'),
			'write'          => str_contains($scopes, 'write'),
			'follow'         => false,
			'push'           => false,
		]);
	}

	/**
	 * @return string The URL the authorize request redirected to
	 */
	private function authorize(array $query): string
	{
		$appHelper = $this->createStub(AppHelper::class);
		$appHelper->method('redirect')->willReturnCallback(function (string $to): never {
			throw new FoundException($to);
		});

		$module = new Authorize(DI::mstdnError(), $appHelper, DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		try {
			$module->handleRequest((new ServerRequest('GET', 'https://friendica.local/oauth/authorize'))->withQueryParams($query));
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		}

		self::fail('The authorize request did not redirect');
	}

	private function authorizeError(array $query): ResponseInterface
	{
		try {
			$this->authorize($query);
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}

		self::fail('The authorize request did not fail');
	}

	private function authorizeQuery(array $query = []): array
	{
		return array_merge([
			'response_type' => 'code',
			'client_id'     => self::CLIENT_ID,
			'redirect_uri'  => self::REDIRECT_URI,
			'scope'         => 'read',
			'state'         => 'xyz',
		], $query);
	}

	/**
	 * @return array<string, string> Query parameters of the given URL
	 */
	private function queryOf(string $url): array
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
		return $query;
	}

	private function post(string $class, array $body): ResponseInterface
	{
		$this->useHttpMethod(Router::POST);

		$module = new $class(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		try {
			$module->handleRequest((new ServerRequest('POST', 'https://friendica.local/oauth/'))->withParsedBody($body));
		} catch (EarlyExitException $e) {
			return $e->getResponse();
		}

		self::fail('The request did not exit early');
	}

	/**
	 * The container shares the response, so the content of an earlier request in the same test would be prepended
	 */
	private function newResponse(): ApiResponse
	{
		return new ApiResponse(DI::l10n(), DI::args(), DI::logger(), DI::baseUrl(), DI::twitterUser(), DI::config());
	}

	private function tokenRequest(array $body = []): ResponseInterface
	{
		return $this->post(Token::class, array_merge([
			'grant_type'    => 'authorization_code',
			'client_id'     => self::CLIENT_ID,
			'client_secret' => self::CLIENT_SECRET,
			'redirect_uri'  => self::REDIRECT_URI,
		], $body));
	}

	private function json(ResponseInterface $response): array
	{
		return json_decode((string) $response->getBody(), true);
	}

	public function testAnonymousUserIsSentToLogin(): void
	{
		$url = $this->authorize($this->authorizeQuery());

		self::assertStringStartsWith('login?', $url);
	}

	public function testUserIsAskedWithoutExistingToken(): void
	{
		$this->login();

		$url = $this->authorize($this->authorizeQuery(['force_login' => 'false']));

		self::assertStringStartsWith('oauth/acknowledge?', $url);
		self::assertSame(self::UID, DI::userSession()->getLocalUserId(), 'force_login=false must not log the user out');

		parse_str($this->queryOf($url)['return_authorize'], $authorize);
		self::assertSame($this->authorizeQuery(), $authorize, 'Only the known parameters are passed on');
	}

	public function testUnknownParametersAreNotPassedOn(): void
	{
		$this->login();

		$url = $this->authorize($this->authorizeQuery(['PHPSESSID' => 'secret', 'oauth_denied' => '']));

		self::assertStringNotContainsString('PHPSESSID', $this->queryOf($url)['return_authorize']);
	}

	public function testCodeIsIssuedAfterAcknowledge(): void
	{
		$this->login();
		DI::session()->set('oauth_acknowledge', true);

		$url = $this->authorize($this->authorizeQuery());

		self::assertStringStartsWith(self::REDIRECT_URI . '?', $url);
		$query = $this->queryOf($url);
		self::assertSame('xyz', $query['state']);
		self::assertNotEmpty($query['code']);
		self::assertTrue(DI::dba()->exists('application-token', ['application-id' => $this->applicationId, 'uid' => self::UID, 'code' => $query['code']]));
		self::assertNull(DI::session()->get('oauth_acknowledge'));
	}

	public function testExistingTokenIssuesNewCodeWithoutAsking(): void
	{
		$this->login();
		$this->createToken('read write');

		$url = $this->authorize($this->authorizeQuery());

		self::assertStringStartsWith(self::REDIRECT_URI . '?', $url);
		self::assertNotSame('existingcode', $this->queryOf($url)['code']);
		self::assertFalse(DI::dba()->exists('application-token', ['code' => 'existingcode']), 'The previous code must not stay valid');
	}

	public function testUserIsAskedAgainForMoreScopes(): void
	{
		$this->login();
		$this->createToken('read');

		$url = $this->authorize($this->authorizeQuery(['scope' => 'read write']));

		self::assertStringStartsWith('oauth/acknowledge?', $url);
	}

	public function testDeniedRequestIsReportedToTheClient(): void
	{
		$this->login();

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['oauth_denied' => '1'])));

		self::assertSame('access_denied', $query['error']);
		self::assertSame('xyz', $query['state']);
	}

	public function testUnsupportedResponseTypeIsReportedToTheClient(): void
	{
		$query = $this->queryOf($this->authorize($this->authorizeQuery(['response_type' => 'token'])));

		self::assertSame('unsupported_response_type', $query['error']);
	}

	public function testMissingRedirectUriIsRejected(): void
	{
		$response = $this->authorizeError($this->authorizeQuery(['redirect_uri' => '']));

		self::assertSame(400, $response->getStatusCode());
		self::assertSame('invalid_request', $this->json($response)['error']);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function unregisteredRedirectUris(): array
	{
		return [
			'other uri'  => ['https://attacker.example/callback'],
			'prefix'     => ['https://client.example/'],
			'only query' => ['?'],
			'empty path' => ['?x=1'],
		];
	}

	#[DataProvider('unregisteredRedirectUris')]
	public function testUnregisteredRedirectUriIsRejected(string $redirect_uri): void
	{
		$response = $this->authorizeError($this->authorizeQuery(['redirect_uri' => $redirect_uri]));

		self::assertSame(401, $response->getStatusCode());
		self::assertSame('invalid_client', $this->json($response)['error']);
	}

	public function testCodeIsExchangedOnlyOnce(): void
	{
		$this->createToken('read write', 'validcode');

		$response = $this->tokenRequest(['code' => 'validcode']);
		self::assertSame(200, $response->getStatusCode());
		self::assertSame('existingaccesstoken', $this->json($response)['access_token']);

		$response = $this->tokenRequest(['code' => 'validcode']);
		self::assertSame(400, $response->getStatusCode());
		self::assertSame('invalid_grant', $this->json($response)['error']);
	}

	public function testExpiredCodeIsRejected(): void
	{
		$this->createToken('read', 'oldcode', 'now - 10 minutes');

		$response = $this->tokenRequest(['code' => 'oldcode']);

		self::assertSame(400, $response->getStatusCode());
		self::assertSame('invalid_grant', $this->json($response)['error']);
	}

	public function testEmptyCodeIsRejected(): void
	{
		$this->createToken('read', '');

		$response = $this->tokenRequest(['code' => '']);

		self::assertSame(400, $response->getStatusCode());
		self::assertSame('invalid_request', $this->json($response)['error']);
	}

	public function testTokenRequestWithoutRedirectUriIsInvalid(): void
	{
		$response = $this->tokenRequest(['code' => 'validcode', 'redirect_uri' => '']);

		self::assertSame(400, $response->getStatusCode());
		self::assertSame('invalid_request', $this->json($response)['error']);
	}

	public function testUnsupportedGrantTypeIsRejected(): void
	{
		$response = $this->tokenRequest(['grant_type' => 'password']);

		self::assertSame(400, $response->getStatusCode());
		self::assertSame('unsupported_grant_type', $this->json($response)['error']);
	}

	public function testTokenRequestWithWrongSecretIsUnauthorized(): void
	{
		$response = $this->tokenRequest(['code' => 'validcode', 'client_secret' => 'wrong']);

		self::assertSame(401, $response->getStatusCode());
		self::assertSame('invalid_client', $this->json($response)['error']);
	}

	public function testTokenIsRevoked(): void
	{
		$this->createToken('read');

		$response = $this->post(Revoke::class, ['client_id' => self::CLIENT_ID, 'client_secret' => self::CLIENT_SECRET, 'token' => 'existingaccesstoken']);

		self::assertSame(200, $response->getStatusCode());
		self::assertFalse(DI::dba()->exists('application-token', ['access_token' => 'existingaccesstoken']));
	}

	public function testRevokeWithWrongSecretIsUnauthorized(): void
	{
		$this->createToken('read');

		$response = $this->post(Revoke::class, ['client_id' => self::CLIENT_ID, 'client_secret' => 'wrong', 'token' => 'existingaccesstoken']);

		self::assertSame(401, $response->getStatusCode());
		self::assertSame('invalid_client', $this->json($response)['error']);
		self::assertTrue(DI::dba()->exists('application-token', ['access_token' => 'existingaccesstoken']));
	}
}
