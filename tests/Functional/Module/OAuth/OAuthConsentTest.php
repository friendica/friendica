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
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\OAuth\Acknowledge;
use Friendica\Module\OAuth\Authorize;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class OAuthConsentTest extends FixtureTestCase
{
	private const UID          = 1042; // Local user from api.fixture.php
	private const CLIENT_ID    = 'oauthclientid';
	private const OTHER_CLIENT = 'otherclientid';
	private const REDIRECT_URI = 'https://client.example/callback';
	private const OTHER_URI    = 'https://other.example/callback';

	private int $applicationId;

	protected function setUp(): void
	{
		parent::setUp();

		$this->applicationId = $this->createApplication(self::CLIENT_ID, 'OAuth test client', self::REDIRECT_URI);
		$this->createApplication(self::OTHER_CLIENT, 'Other client', self::OTHER_URI);

		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		DI::session()->clear();
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	private function createApplication(string $client_id, string $name, string $redirect_uri): int
	{
		DI::dba()->insert('application', [
			'client_id'     => $client_id,
			'client_secret' => 'secret',
			'name'          => $name,
			'redirect_uri'  => $redirect_uri . ' urn:ietf:wg:oauth:2.0:oob',
			'scopes'        => 'read write',
			'read'          => true,
			'write'         => true,
			'follow'        => false,
			'push'          => false,
		]);
		return DI::dba()->lastInsertId();
	}

	private function login(): void
	{
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
	}

	private function createToken(string $scopes): void
	{
		DI::dba()->insert('application-token', [
			'application-id' => $this->applicationId,
			'uid'            => self::UID,
			'code'           => 'existingcode',
			'access_token'   => 'existingaccesstoken',
			'created_at'     => DateTimeFormat::utcNow(),
			'scopes'         => $scopes,
			'read'           => str_contains($scopes, 'read'),
			'write'          => str_contains($scopes, 'write'),
			'follow'         => false,
			'push'           => false,
		]);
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

	private function newResponse(): ApiResponse
	{
		return new ApiResponse(DI::l10n(), DI::args(), DI::logger(), DI::baseUrl(), DI::twitterUser());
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
	 * @return string The rendered consent page
	 */
	private function consentPage(array|string $query, array $extra = []): string
	{
		$this->useHttpMethod(Router::GET);
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		$module = new Acknowledge(DI::mstdnError(), $this->redirectingAppHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		$response = $module->handleRequest((new ServerRequest('GET', 'https://friendica.local/oauth/acknowledge'))->withQueryParams(array_merge(['return_authorize' => is_array($query) ? http_build_query($query) : $query], $extra)));

		return (string) $response->getBody();
	}

	/**
	 * The form is sent to the address of the consent page
	 *
	 * @return string The URL the acknowledge form redirected to
	 */
	private function submitConsent(array|string $query, array $body): string
	{
		$this->useHttpMethod(Router::POST);

		$module = new Acknowledge(DI::mstdnError(), $this->redirectingAppHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);

		try {
			$module->handleRequest((new ServerRequest('POST', 'https://friendica.local/oauth/acknowledge'))->withQueryParams(['return_authorize' => is_array($query) ? http_build_query($query) : $query])->withParsedBody($body));
		} catch (FoundException $redirect) {
			return $redirect->getMessage();
		}

		self::fail('The acknowledge form did not redirect');
	}

	/**
	 * @return string The URL the acknowledge form redirected to
	 */
	private function acceptConsent(array|string $query): string
	{
		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('oauth_acknowledge');

		return $this->submitConsent($query, ['form_security_token' => $_REQUEST['form_security_token']]);
	}

	public function testUserIsAskedWithoutExistingToken(): void
	{
		$this->login();

		$url = $this->authorize($this->authorizeQuery(['PHPSESSID' => 'secret']));

		self::assertStringStartsWith('oauth/acknowledge?', $url);
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
		self::assertArrayNotHasKey('application', $query);
		parse_str($query['return_authorize'], $authorize);
		self::assertSame($this->authorizeQuery(), $authorize, 'Only the known parameters are passed on');
	}

	public function testConsentPageShowsApplicationFromDatabase(): void
	{
		$this->login();

		$page = $this->consentPage($this->authorizeQuery(), ['application' => 'Crafted name']);

		self::assertStringContainsString('OAuth test client', $page);
		self::assertStringNotContainsString('Crafted name', $page);
		self::assertStringContainsString(self::REDIRECT_URI, $page);
		self::assertStringContainsString('name="form_security_token"', $page);
	}

	public function testConsentPageForUnknownClientIsNotFound(): void
	{
		$this->login();

		$this->expectException(NotFoundException::class);

		$this->consentPage($this->authorizeQuery(['client_id' => 'unknown']));
	}

	public function testConsentPageWithInvalidRequestIsNotFound(): void
	{
		$this->login();

		$this->expectException(NotFoundException::class);

		$this->consentPage([], ['return_authorize' => ['client_id' => self::CLIENT_ID]]);
	}

	public function testConsentRequiresFormToken(): void
	{
		$this->login();

		try {
			$this->submitConsent($this->authorizeQuery(), []);
			self::fail('The consent was accepted without a form token');
		} catch (ForbiddenException) {
		}

		self::assertNull(DI::session()->get('oauth_acknowledge'));
	}

	public static function dataOtherRequests(): array
	{
		return [
			'application'  => [['client_id' => self::OTHER_CLIENT, 'redirect_uri' => self::OTHER_URI]],
			'redirect uri' => [['redirect_uri' => 'urn:ietf:wg:oauth:2.0:oob']],
			'scope'        => [['scope' => 'read write']],
			'state'        => [['state' => 'other']],
		];
	}

	#[DataProvider('dataOtherRequests')]
	public function testConsentIsBoundToTheRequest(array $other): void
	{
		$this->login();
		$this->acceptConsent($this->authorizeQuery());

		$url = $this->authorize($this->authorizeQuery($other));

		self::assertStringStartsWith('oauth/acknowledge?', $url);
	}

	public function testConsentIsGivenForTheSubmittedPage(): void
	{
		$this->login();
		$this->consentPage($this->authorizeQuery());
		$this->consentPage($this->authorizeQuery(['client_id' => self::OTHER_CLIENT, 'redirect_uri' => self::OTHER_URI]));

		$url = $this->acceptConsent($this->authorizeQuery());

		self::assertSame('oauth/authorize?' . http_build_query($this->authorizeQuery()), $url);
	}

	public function testConsentPageShowsTheAuthorizedApplication(): void
	{
		$this->login();
		$query = http_build_query($this->authorizeQuery(['client_id' => self::OTHER_CLIENT, 'redirect_uri' => self::OTHER_URI])) . '#&' . http_build_query($this->authorizeQuery());

		$page = $this->consentPage($query);
		$url  = $this->acceptConsent($query);

		self::assertStringContainsString('OAuth test client', $page);
		self::assertSame('oauth/authorize?' . http_build_query($this->authorizeQuery()), $url);
	}

	public function testCodeIsIssuedAfterConsent(): void
	{
		$this->login();
		$this->acceptConsent($this->authorizeQuery());

		$url = $this->authorize($this->authorizeQuery());

		self::assertStringStartsWith(self::REDIRECT_URI . '?', $url);
		self::assertNull(DI::session()->get('oauth_acknowledge'));
	}

	public function testConsentForFailedRequestIsNotReusedByAnotherApplication(): void
	{
		$this->login();
		$this->acceptConsent($this->authorizeQuery(['response_type' => 'invalid']));

		$url = $this->authorize($this->authorizeQuery(['client_id' => self::OTHER_CLIENT, 'redirect_uri' => self::OTHER_URI]));

		self::assertStringStartsWith('oauth/acknowledge?', $url);
		self::assertNull(DI::session()->get('oauth_acknowledge'));
	}

	public function testConsentIsClearedByEveryAuthorizeRequest(): void
	{
		$this->login();
		$this->acceptConsent($this->authorizeQuery());

		try {
			$this->authorize($this->authorizeQuery(['response_type' => 'invalid']));
			self::fail('The invalid request did not fail');
		} catch (EarlyExitException) {
		}

		self::assertNull(DI::session()->get('oauth_acknowledge'));
	}

	public function testExistingTokenIssuesCodeWithoutAsking(): void
	{
		$this->login();
		$this->createToken('read write');

		$url = $this->authorize($this->authorizeQuery());

		self::assertStringStartsWith(self::REDIRECT_URI . '?', $url);
	}

	public function testUserIsAskedAgainForMoreScopes(): void
	{
		$this->login();
		$this->createToken('read');

		$url = $this->authorize($this->authorizeQuery(['scope' => 'read write']));

		self::assertStringStartsWith('oauth/acknowledge?', $url);
	}

	public function testUnregisteredScopeIsRejected(): void
	{
		$this->login();
		$this->acceptConsent($this->authorizeQuery(['scope' => 'read follow']));

		try {
			$this->authorize($this->authorizeQuery(['scope' => 'read follow']));
			self::fail('A token with an unregistered scope was issued');
		} catch (EarlyExitException $e) {
			self::assertSame(422, $e->getResponse()->getStatusCode());
		}

		self::assertFalse(DI::dba()->exists('application-token', ['application-id' => $this->applicationId, 'uid' => self::UID]));
	}

	public function testGranularScopeIsCoveredByTheRegisteredScope(): void
	{
		$this->login();
		$this->acceptConsent($this->authorizeQuery(['scope' => 'read:follows write:follows']));

		$url = $this->authorize($this->authorizeQuery(['scope' => 'read:follows write:follows']));

		self::assertStringStartsWith(self::REDIRECT_URI . '?', $url);
		$token = DI::dba()->selectFirst('application-token', ['read', 'write', 'follow', 'push'], ['application-id' => $this->applicationId, 'uid' => self::UID]);
		self::assertEquals(['read' => 1, 'write' => 1, 'follow' => 0, 'push' => 0], $token);
	}

	public function testGranularScopeIsCoveredByTheExistingToken(): void
	{
		$this->login();
		$this->createToken('read write');

		$url = $this->authorize($this->authorizeQuery(['scope' => 'write:follows']));

		self::assertStringStartsWith(self::REDIRECT_URI . '?', $url);
	}

	public function testCodeIsDisplayedForOobWithSeveralRegisteredUris(): void
	{
		$this->login();
		$this->createToken('read');
		$this->useHttpMethod(Router::GET);

		$module   = new Authorize(DI::mstdnError(), $this->redirectingAppHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $this->newResponse(), []);
		$response = $module->handleRequest((new ServerRequest('GET', 'https://friendica.local/oauth/authorize'))->withQueryParams($this->authorizeQuery(['redirect_uri' => 'urn:ietf:wg:oauth:2.0:oob'])));

		self::assertStringContainsString('existingcode', (string) $response->getBody());
	}
}
