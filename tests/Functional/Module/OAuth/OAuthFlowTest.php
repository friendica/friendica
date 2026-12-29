<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\OAuth;

use Friendica\App\Router;
use Friendica\AppHelper;
use Friendica\BaseModule;
use Friendica\Core\EarlyExitException;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Model\User\Cookie;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\Api\Mastodon\Apps;
use Friendica\Module\OAuth\Acknowledge;
use Friendica\Module\OAuth\Authorize;
use Friendica\Module\OAuth\Revoke;
use Friendica\Module\OAuth\Token;
use Friendica\Module\Response;
use Friendica\Module\WellKnown\OAuthAuthorizationServer;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\StaticCookie;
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
		unset($_REQUEST['form_security_token'], $_SERVER['HTTP_AUTHORIZATION']);
		StaticCookie::clearStatic();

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
		$this->useHttpMethod(Router::GET);

		$module = new Authorize(DI::mstdnError(), $this->redirectingAppHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		try {
			$module->handleRequest((new ServerRequest('GET', 'https://friendica.local/oauth/authorize'))->withQueryParams($query));
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		}

		self::fail('The authorize request did not redirect');
	}

	/**
	 * @return string The page that is displayed when the authorize request doesn't redirect
	 */
	private function authorizePage(array $query): string
	{
		$this->useHttpMethod(Router::GET);

		$module = new Authorize(DI::mstdnError(), $this->redirectingAppHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		$response = $module->handleRequest((new ServerRequest('GET', 'https://friendica.local/oauth/authorize'))->withQueryParams($query));

		return (string) $response->getBody();
	}

	/**
	 * Returns an AppHelper whose redirect() throws a FoundException with the target as message
	 */
	private function redirectingAppHelper(): AppHelper
	{
		$appHelper = $this->createStub(AppHelper::class);
		$appHelper->method('redirect')->willReturnCallback(function (string $to): never {
			throw new FoundException($to);
		});
		return $appHelper;
	}

	/**
	 * @return string The rendered consent page
	 */
	private function consentPage(array $query): string
	{
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		$module = new Acknowledge(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		$response = $module->handleRequest((new ServerRequest('GET', 'https://friendica.local/oauth/acknowledge'))->withQueryParams(['return_authorize' => http_build_query($query)]));

		return (string) $response->getBody();
	}

	/**
	 * @return string The URL the acknowledge form redirected to
	 */
	private function submitConsent(array $body): string
	{
		$this->useHttpMethod(Router::POST);

		$module = new Acknowledge(DI::mstdnError(), $this->redirectingAppHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		try {
			$module->handleRequest((new ServerRequest('POST', 'https://friendica.local/oauth/acknowledge'))->withParsedBody($body));
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		}

		self::fail('The acknowledge form did not redirect');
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
		DI::session()->set('oauth_acknowledge', self::CLIENT_ID);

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

	public function testProfileIsPartOfRead(): void
	{
		$this->login();
		$this->createToken('read');

		$url = $this->authorize($this->authorizeQuery(['scope' => 'profile']));

		self::assertStringStartsWith(self::REDIRECT_URI . '?', $url);
	}

	public function testUserIsAskedAgainForReadAfterProfile(): void
	{
		$this->login();
		$this->createToken('profile');

		$url = $this->authorize($this->authorizeQuery(['scope' => 'read']));

		self::assertStringStartsWith('oauth/acknowledge?', $url);
	}

	public function testApplicationWithProfileCanNotRequestRead(): void
	{
		$response = $this->post(Apps::class, ['client_name' => 'Profile client', 'redirect_uris' => self::REDIRECT_URI, 'scopes' => 'profile']);
		self::assertSame(200, $response->getStatusCode());
		self::assertTrue(DI::dba()->exists('application', ['name' => 'Profile client', 'scopes' => 'profile', 'read' => false, 'write' => false, 'follow' => false, 'push' => false]));

		$this->login();
		$client_id = $this->json($response)['client_id'];

		$url = $this->authorize($this->authorizeQuery(['client_id' => $client_id, 'scope' => 'profile']));
		self::assertStringStartsWith('oauth/acknowledge?', $url);

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['client_id' => $client_id, 'scope' => 'profile read'])));
		self::assertSame('invalid_scope', $query['error']);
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
		$this->login();

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['response_type' => 'token'])));

		self::assertSame('unsupported_response_type', $query['error']);
	}

	/**
	 * @return array<string, array{array<string, string>, string}>
	 */
	public static function anonymousErrors(): array
	{
		return [
			'unsupported response type' => [['response_type' => 'token'], 'unsupported_response_type'],
			'denied'                    => [['oauth_denied' => '1'], 'access_denied'],
			'unregistered scope'        => [['scope' => 'follow'], 'invalid_scope'],
		];
	}

	#[DataProvider('anonymousErrors')]
	public function testErrorsForAnonymousUsersAreNotRedirected(array $query, string $error): void
	{
		$response = $this->authorizeError($this->authorizeQuery($query));

		self::assertSame(400, $response->getStatusCode());
		self::assertSame($error, $this->json($response)['error']);
	}

	public function testClientSecretIsNotPassedOn(): void
	{
		$url = $this->authorize($this->authorizeQuery(['client_secret' => self::CLIENT_SECRET]));

		self::assertStringStartsWith('login?', $url);
		self::assertStringNotContainsString(self::CLIENT_SECRET, $url);
	}

	public function testStateIsOnlyReturnedWhenSent(): void
	{
		$this->login();
		DI::session()->set('oauth_acknowledge', self::CLIENT_ID);

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['state' => ''])));
		self::assertNotEmpty($query['code']);
		self::assertArrayNotHasKey('state', $query);

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['state' => '', 'response_type' => 'token'])));
		self::assertSame('unsupported_response_type', $query['error']);
		self::assertArrayNotHasKey('state', $query);
	}

	/**
	 * @return array<string, array{string, string, array<string, bool>}>
	 */
	public static function grantedScopes(): array
	{
		return [
			'granular scope' => ['write:follows', 'write:follows', ['read' => false, 'write' => true, 'follow' => false]],
			'unknown scope'  => ['read admin:read', 'read', ['read' => true, 'write' => false, 'follow' => false]],
			'profile'        => ['profile', 'profile', ['read' => false, 'write' => false, 'follow' => false]],
			'profile + read' => ['read profile', 'read profile', ['read' => true, 'write' => false, 'follow' => false]],
			'duplicates'     => ['read read:statuses read', 'read read:statuses', ['read' => true, 'write' => false, 'follow' => false]],
		];
	}

	#[DataProvider('grantedScopes')]
	public function testOnlySupportedScopesAreGranted(string $requested, string $granted, array $flags): void
	{
		$this->login();
		DI::session()->set('oauth_acknowledge', self::CLIENT_ID);

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['scope' => $requested])));

		self::assertTrue(DI::dba()->exists('application-token', array_merge(['application-id' => $this->applicationId, 'uid' => self::UID, 'scopes' => $granted], $flags)));
		self::assertSame($granted, $this->json($this->tokenRequest(['code' => $query['code']]))['scope']);
	}

	public function testOnlyUnknownScopesAreReportedToTheClient(): void
	{
		$this->login();

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['scope' => 'admin:read'])));

		self::assertSame('invalid_scope', $query['error']);
		self::assertFalse(DI::dba()->exists('application-token', ['application-id' => $this->applicationId, 'uid' => self::UID]));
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

	/**
	 * @return array<string, array{array<string, string>}>
	 */
	public static function clientCredentialsRequests(): array
	{
		return [
			'without redirect_uri' => [[]],
			'with redirect_uri'    => [['redirect_uri' => self::REDIRECT_URI]],
		];
	}

	#[DataProvider('clientCredentialsRequests')]
	public function testClientCredentialsReturnAppToken(array $body): void
	{
		$response = $this->post(Token::class, array_merge([
			'grant_type'    => 'client_credentials',
			'client_id'     => self::CLIENT_ID,
			'client_secret' => self::CLIENT_SECRET,
		], $body));

		self::assertSame(200, $response->getStatusCode());
		$token = $this->json($response);
		self::assertNotEmpty($token['access_token']);
		self::assertSame('read', $token['scope']);
		self::assertTrue(DI::dba()->exists('application-token', ['application-id' => $this->applicationId, 'uid' => 0, 'access_token' => $token['access_token'], 'scopes' => 'read']));
	}

	public function testClientCredentialsWithWrongSecretAreUnauthorized(): void
	{
		$response = $this->post(Token::class, [
			'grant_type'    => 'client_credentials',
			'client_id'     => self::CLIENT_ID,
			'client_secret' => 'wrong',
		]);

		self::assertSame(401, $response->getStatusCode());
		self::assertSame('invalid_client', $this->json($response)['error']);
	}

	public function testTokenResponseReportsGrantedScopes(): void
	{
		$this->createToken('read', 'validcode');

		$response = $this->tokenRequest(['code' => 'validcode']);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame('read', $this->json($response)['scope']);
	}

	public function testConsentPageShowsApplicationScopesAndRedirectUri(): void
	{
		$this->login();

		$page = $this->consentPage($this->authorizeQuery(['scope' => 'read write', 'client_name' => 'Crafted name']));

		self::assertStringContainsString('OAuth test client', $page);
		self::assertStringNotContainsString('Crafted name', $page);
		self::assertStringContainsString('Read your posts, contacts, notifications and settings', $page);
		self::assertStringContainsString('Create posts and change your contacts, settings and other data', $page);
		self::assertStringNotContainsString('Follow, unfollow, block and mute contacts', $page);
		self::assertStringNotContainsString('Read your profile information', $page);
		self::assertStringContainsString(self::REDIRECT_URI, $page);
		self::assertSame('oauth/authorize?' . http_build_query($this->authorizeQuery(['scope' => 'read write', 'client_name' => 'Crafted name'])), DI::session()->get('return_path'));
	}

	public function testConsentPageForProfileDoesNotListRead(): void
	{
		$this->login();

		$page = $this->consentPage($this->authorizeQuery(['scope' => 'profile']));

		self::assertStringContainsString('Read your profile information', $page);
		self::assertStringNotContainsString('Read your posts, contacts, notifications and settings', $page);
	}

	public function testConsentPageWithoutScopeListsRead(): void
	{
		$this->login();

		$page = $this->consentPage($this->authorizeQuery(['scope' => '']));

		self::assertStringContainsString('Read your posts, contacts, notifications and settings', $page);
		self::assertStringNotContainsString('Read your profile information', $page);
	}

	public function testConsentPageForUnknownClientIsNotFound(): void
	{
		$this->login();

		$this->expectException(NotFoundException::class);

		$this->consentPage($this->authorizeQuery(['client_id' => 'unknown']));
	}

	public function testConsentRequiresFormToken(): void
	{
		$this->login();
		DI::session()->set('return_path', 'oauth/authorize?' . http_build_query($this->authorizeQuery()));

		$this->expectException(ForbiddenException::class);

		$this->submitConsent(['action' => 'authorize']);
	}

	public function testAcceptedConsentReturnsToAuthorize(): void
	{
		$this->login();
		$return_path = 'oauth/authorize?' . http_build_query($this->authorizeQuery());
		DI::session()->set('return_path', $return_path);
		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('oauth_acknowledge');

		self::assertSame($return_path, $this->submitConsent(['action' => 'authorize', 'form_security_token' => $_REQUEST['form_security_token']]));
		self::assertSame(self::CLIENT_ID, DI::session()->get('oauth_acknowledge'));
	}

	public function testConsentForAnotherApplicationIsNotUsed(): void
	{
		$this->login();
		DI::session()->set('oauth_acknowledge', 'otherclientid');

		$url = $this->authorize($this->authorizeQuery());

		self::assertStringStartsWith('oauth/acknowledge?', $url);
		self::assertNull(DI::session()->get('oauth_acknowledge'));
	}

	public function testConsentIsClearedByFailedAuthorizeRequest(): void
	{
		$this->login();
		DI::session()->set('oauth_acknowledge', self::CLIENT_ID);

		$this->authorize($this->authorizeQuery(['response_type' => 'token']));

		self::assertNull(DI::session()->get('oauth_acknowledge'));
	}

	public function testDeniedConsentIsReportedToTheClient(): void
	{
		$this->login();
		$return_path = 'oauth/authorize?' . http_build_query($this->authorizeQuery());
		DI::session()->set('return_path', $return_path);
		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('oauth_acknowledge');

		$url = $this->submitConsent(['action' => 'deny', 'form_security_token' => $_REQUEST['form_security_token']]);

		self::assertSame($return_path . '&oauth_denied=1', $url);
		self::assertNull(DI::session()->get('oauth_acknowledge'));

		// The authorize module then sends the error to the client
		$query = $this->queryOf($this->authorize($this->queryOf($url)));
		self::assertSame('access_denied', $query['error']);
		self::assertSame('xyz', $query['state']);
	}

	public function testUnregisteredScopeIsReportedToTheClient(): void
	{
		$this->login();

		$query = $this->queryOf($this->authorize($this->authorizeQuery(['scope' => 'read follow'])));

		self::assertSame('invalid_scope', $query['error']);
		self::assertSame('xyz', $query['state']);
		self::assertFalse(DI::dba()->exists('application-token', ['application-id' => $this->applicationId, 'uid' => self::UID]));
	}

	public function testEmptyScopeDefaultsToRead(): void
	{
		$this->login();
		DI::session()->set('oauth_acknowledge', self::CLIENT_ID);

		$this->authorize($this->authorizeQuery(['scope' => '']));

		self::assertTrue(DI::dba()->exists('application-token', ['application-id' => $this->applicationId, 'uid' => self::UID, 'scopes' => 'read', 'read' => true]));
	}

	public function testForceLoginLogsTheUserOut(): void
	{
		$this->dice = $this->dice->addRule(Cookie::class, ['instanceOf' => StaticCookie::class]);
		DI::init($this->dice);
		$this->login();
		DI::cookie()->set('uid', self::UID);

		$url = $this->authorize($this->authorizeQuery(['force_login' => 'true']));

		self::assertStringStartsWith('login?', $url);
		self::assertSame('', StaticCookie::$_COOKIE[Cookie::NAME], 'The "remember me" cookie must be cleared');
		self::assertLessThan(time(), StaticCookie::$_EXPIRE);
		self::assertFalse(DI::userSession()->getLocalUserId(), 'The session must be cleared');

		parse_str($this->queryOf($url)['return_authorize'], $authorize);
		self::assertArrayNotHasKey('force_login', $authorize, 'The user must not be logged out again after the login');
	}

	public function testOutOfBandCodeIsDisplayed(): void
	{
		$this->login();
		$this->createToken('read write');

		$page = $this->authorizePage($this->authorizeQuery(['redirect_uri' => 'urn:ietf:wg:oauth:2.0:oob']));

		$token = DI::dba()->selectFirst('application-token', ['code'], ['application-id' => $this->applicationId, 'uid' => self::UID]);
		self::assertNotSame('existingcode', $token['code']);
		self::assertStringContainsString($token['code'], $page);
	}

	public function testOutOfBandErrorIsReturnedAsJson(): void
	{
		$response = $this->authorizeError($this->authorizeQuery(['redirect_uri' => 'urn:ietf:wg:oauth:2.0:oob', 'response_type' => 'token']));

		self::assertSame(400, $response->getStatusCode());
		self::assertSame('unsupported_response_type', $this->json($response)['error']);
	}

	public function testConsentPageForOutOfBandFlow(): void
	{
		$this->login();

		$page = $this->consentPage($this->authorizeQuery(['redirect_uri' => 'urn:ietf:wg:oauth:2.0:oob']));

		self::assertStringContainsString('The authorization code will be displayed to you', $page);
		self::assertStringNotContainsString('urn:ietf:wg:oauth:2.0:oob', $page);
	}

	public function testClientCredentialsWithUnregisteredScopeAreRejected(): void
	{
		$response = $this->post(Token::class, [
			'grant_type'    => 'client_credentials',
			'client_id'     => self::CLIENT_ID,
			'client_secret' => self::CLIENT_SECRET,
			'scope'         => 'write follow push',
		]);

		self::assertSame(400, $response->getStatusCode());
		self::assertSame('invalid_scope', $this->json($response)['error']);
		self::assertFalse(DI::dba()->exists('application-token', ['application-id' => $this->applicationId, 'uid' => 0]));
	}

	public function testClientCredentialsWithEmptyScopeGetRead(): void
	{
		$response = $this->post(Token::class, [
			'grant_type'    => 'client_credentials',
			'client_id'     => self::CLIENT_ID,
			'client_secret' => self::CLIENT_SECRET,
			'scope'         => '',
		]);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame('read', $this->json($response)['scope']);
	}

	public function testClientCredentialsReportOnlySupportedScopes(): void
	{
		$response = $this->post(Token::class, [
			'grant_type'    => 'client_credentials',
			'client_id'     => self::CLIENT_ID,
			'client_secret' => self::CLIENT_SECRET,
			'scope'         => 'read admin:read',
		]);

		self::assertSame(200, $response->getStatusCode());
		self::assertSame('read', $this->json($response)['scope']);
	}

	public function testWrongSecretFromBasicAuthHeaderRequestsAuthentication(): void
	{
		$_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode(self::CLIENT_ID . ':wrong');

		$response = $this->post(Token::class, ['grant_type' => 'client_credentials']);

		self::assertSame(401, $response->getStatusCode());
		self::assertSame('invalid_client', $this->json($response)['error']);
		self::assertSame('Basic realm="Friendica"', $response->getHeaderLine('WWW-Authenticate'));
	}

	public function testWrongSecretInBodyDoesNotRequestAuthentication(): void
	{
		$response = $this->tokenRequest(['code' => 'validcode', 'client_secret' => 'wrong']);

		self::assertSame(401, $response->getStatusCode());
		self::assertFalse($response->hasHeader('WWW-Authenticate'));
	}

	public function testClientCredentialsFromBasicAuthHeader(): void
	{
		$_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . base64_encode(self::CLIENT_ID . ':' . self::CLIENT_SECRET);

		$response = $this->post(Token::class, ['grant_type' => 'client_credentials']);

		self::assertSame(200, $response->getStatusCode());
		self::assertNotEmpty($this->json($response)['access_token']);
	}

	/**
	 * @return array<string, array{array<string, string>}>
	 */
	public static function incompleteClientCredentials(): array
	{
		return [
			'missing client_id'     => [['client_id' => '']],
			'missing client_secret' => [['client_secret' => '']],
		];
	}

	#[DataProvider('incompleteClientCredentials')]
	public function testIncompleteClientCredentialsAreUnauthorized(array $body): void
	{
		$response = $this->tokenRequest(array_merge(['code' => 'validcode'], $body));

		self::assertSame(401, $response->getStatusCode());
		self::assertSame('invalid_client', $this->json($response)['error']);
	}

	public function testAuthorizationServerMetadata(): void
	{
		$module = new OAuthAuthorizationServer(DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), new Response(), [], [], DI::eventDispatcher());

		try {
			$module->handleRequest(new ServerRequest('GET', 'https://friendica.local/.well-known/oauth-authorization-server'));
			self::fail('The request did not exit early');
		} catch (EarlyExitException $e) {
			$metadata = $this->json($e->getResponse());
		}

		$baseUrl = (string) DI::baseUrl();
		self::assertSame($baseUrl, $metadata['issuer']);
		self::assertSame($baseUrl . '/oauth/authorize', $metadata['authorization_endpoint']);
		self::assertSame($baseUrl . '/oauth/token', $metadata['token_endpoint']);
		self::assertSame($baseUrl . '/oauth/revoke', $metadata['revocation_endpoint']);
		self::assertSame($baseUrl . '/api/v1/apps', $metadata['app_registration_endpoint']);
		self::assertSame(['read', 'write', 'follow', 'push', 'profile'], $metadata['scopes_supported']);
		self::assertSame(['code'], $metadata['response_types_supported']);
		self::assertSame(['query'], $metadata['response_modes_supported']);
		self::assertSame(['authorization_code', 'client_credentials'], $metadata['grant_types_supported']);
	}

	/**
	 * @return array<string, array{array<mixed>, string}>
	 */
	public static function registeredRedirectUris(): array
	{
		return [
			'several uris'       => [['https://a.example/cb', 'https://b.example/cb'], 'https://a.example/cb https://b.example/cb'],
			'empty entries'      => [['https://a.example/cb', '', ' '], 'https://a.example/cb'],
			'non-string entries' => [['https://a.example/cb', ['a' => 'x'], ['x']], 'https://a.example/cb'],
			'whitespace'         => [[' https://a.example/cb '], 'https://a.example/cb'],
		];
	}

	#[DataProvider('registeredRedirectUris')]
	public function testAppRegistrationJoinsRedirectUris(array $redirect_uris, string $expected): void
	{
		$response = $this->post(Apps::class, ['client_name' => 'Registered client', 'redirect_uris' => $redirect_uris]);

		self::assertSame(200, $response->getStatusCode());
		$application = DI::dba()->selectFirst('application', ['redirect_uri'], ['name' => 'Registered client']);
		self::assertSame($expected, $application['redirect_uri']);
		self::assertSame(explode(' ', $expected), $this->json($response)['redirect_uris']);
	}

	public function testAppRegistrationMapsGranularScopes(): void
	{
		$response = $this->post(Apps::class, ['client_name' => 'Granular client', 'redirect_uris' => self::REDIRECT_URI, 'scopes' => 'read write:follows admin:read']);

		self::assertSame(200, $response->getStatusCode());
		self::assertTrue(DI::dba()->exists('application', ['name' => 'Granular client', 'read' => true, 'write' => true, 'follow' => false, 'push' => false]));
	}
}
