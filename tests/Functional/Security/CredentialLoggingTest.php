<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Security;

use Friendica\App;
use Friendica\App\Router;
use Friendica\AppHelper;
use Friendica\BaseModule;
use Friendica\Capabilities\ICanHandleRequests;
use Friendica\Core\Container;
use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Module\Magic;
use Friendica\Module\OAuth\Authorize;
use Friendica\Module\OAuth\Revoke;
use Friendica\Module\OAuth\Token;
use Friendica\Module\Register;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\UnauthorizedException;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Security\BasicAuth;
use Friendica\Security\OAuth;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\RecordingLogger;
use Friendica\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Passwords and session cookies must never reach the log.
 * Secrets of applications must not be logged with the default log level.
 */
final class CredentialLoggingTest extends FixtureTestCase
{
	private const SECRET       = 'S3cret-value';
	private const CLIENT_ID    = 'loggingclient';
	private const REDIRECT_URI = 'https://client.example/callback';

	private const BELOW_DEFAULT_LEVEL = [LogLevel::DEBUG, LogLevel::INFO];

	private RecordingLogger $logger;

	private array $server;

	protected function setUp(): void
	{
		parent::setUp();

		$this->server = $_SERVER;
		$this->dice   = $this->dice->addRule(LoggerInterface::class, ['instanceOf' => RecordingLogger::class, 'shared' => true, 'call' => null]);
		DI::init($this->dice);

		$logger = DI::logger();
		self::assertInstanceOf(RecordingLogger::class, $logger);
		$this->logger = $logger;

		DI::session()->clear();
		BasicAuth::setCurrentUserID();
	}

	protected function tearDown(): void
	{
		$_SERVER  = $this->server;
		$_POST    = [];
		$_REQUEST = [];
		BasicAuth::setCurrentUserID();

		parent::tearDown();
	}

	public static function rejectedRegistrations(): array
	{
		return [
			'filled honeypot'  => ['Tar pit', ['email' => 'bot']],
			'different emails' => ['Mail mismatch', ['repeat' => 'other@example.org']],
		];
	}

	#[DataProvider('rejectedRegistrations')]
	public function testRejectedRegistration(string $message, array $fields): void
	{
		DI::config()->set('config', 'register_policy', Register::OPEN);
		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('register');
		$_POST                           = $fields + [
			'register_type' => '',
			'username'      => 'New Comer',
			'nickname'      => 'newcomer',
			'field1'        => 'newcomer@example.org',
			'repeat'        => 'newcomer@example.org',
			'email'         => '',
			'password1'     => self::SECRET,
			'confirm'       => self::SECRET,
		];

		$this->call(DI::getDice()->create(Register::class, [$_SERVER, []]), 'post', FoundException::class);

		$this->assertLoggedWithoutSecret($message);
	}

	public function testRegistrationWithoutRecordForApproval(): void
	{
		DI::config()->set('config', 'register_policy', Register::APPROVE);
		DI::config()->set('config', 'admin_email', 'admin@friendica.local');
		DI::dba()->insert('user', ['username' => 'Admin', 'nickname' => 'loggingadmin', 'email' => 'admin@friendica.local', 'verified' => true, 'login_date' => DateTimeFormat::utcNow()]);
		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('register');
		$_POST                           = [
			'register_type' => '',
			'username'      => 'New Comer',
			'nickname'      => 'newcomer',
			'field1'        => 'newcomer@example.org',
			'repeat'        => 'newcomer@example.org',
			'email'         => '',
			'password1'     => self::SECRET,
			'confirm'       => self::SECRET,
			'permonlybox'   => ['not a text'],
		];

		$this->call(DI::getDice()->create(Register::class, [$_SERVER, []]), 'post', FoundException::class);

		$user = DI::dba()->selectFirst('user', ['uid'], ['nickname' => 'newcomer']);
		self::assertSame(['uid' => $user['uid']], $this->contextOf('Unable to create a `register` record.'));
	}

	public static function invalidInboxSignatures(): array
	{
		$invalid = 'Invalid HTTP signature, message will not be trusted.';
		$actor   = 'https://friendica.local/profile/selfcontact';

		return [
			'no signature'         => [[], ['No signature header', $invalid]],
			'no key id'            => [['HTTP_SIGNATURE' => 'algorithm="rsa-sha256",headers="date",signature="AAAA"'], ['No keyId', $invalid]],
			'missing signed field' => [['HTTP_SIGNATURE' => 'keyId="' . $actor . '",algorithm="rsa-sha256",headers="x-missing",signature="AAAA"'], ['Requested header field not found', $invalid]],
		];
	}

	#[DataProvider('invalidInboxSignatures')]
	public function testInvalidInboxSignature(array $signature, array $messages): void
	{
		DI::dba()->update('apcontact', ['updated' => DateTimeFormat::utcNow()], ['url' => 'https://friendica.local/profile/selfcontact']);

		$body = json_encode([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => 'https://friendica.local/activities/1',
			'type'     => 'Undo',
			'actor'    => 'https://friendica.local/profile/selfcontact',
			'object'   => ['id' => 'https://friendica.local/activities/2', 'type' => 'Like'],
		], JSON_THROW_ON_ERROR);
		$server = $signature + ['HTTP_USER_AGENT' => 'Remote', 'HTTP_COOKIE' => 'PHPSESSID=' . self::SECRET, 'MYSQL_PASSWORD' => self::SECRET];

		Receiver::processInbox($body, $server, 0);

		foreach ($messages as $message) {
			$this->assertLoggedWithoutSecret($message);
		}
		self::assertSame('Remote', $this->contextOf(end($messages))['agent']);
	}

	public function testExpiredFormTokenWithRedirect(): void
	{
		$_REQUEST = ['form_security_token' => '1.x', 'password' => self::SECRET];

		try {
			BaseModule::checkFormSecurityTokenRedirectOnError('/settings/account', 'settings');
			self::fail('The expired token was accepted');
		} catch (FoundException) {
		}

		$this->assertLoggedWithoutSecret('checkFormSecurityToken failed');
	}

	public function testExpiredFormTokenWithError(): void
	{
		$_REQUEST = ['form_security_token' => '1.x', 'password' => self::SECRET];

		try {
			BaseModule::checkFormSecurityTokenForbiddenOnError('settings');
			self::fail('The expired token was accepted');
		} catch (ForbiddenException) {
		}

		$this->assertLoggedWithoutSecret('checkFormSecurityToken failed');
	}

	public function testDeniedBasicAuth(): void
	{
		$_SERVER['PHP_AUTH_USER']      = 'selfcontact';
		$_SERVER['PHP_AUTH_PW']        = self::SECRET;
		$_SERVER['HTTP_AUTHORIZATION'] = 'Basic ' . self::SECRET;

		try {
			BasicAuth::getCurrentUserID(true);
			self::fail('The wrong password was accepted');
		} catch (UnauthorizedException) {
		}

		$this->assertLoggedWithoutSecret('Access denied');
		self::assertSame('selfcontact', $this->contextOf('Access denied')['user']);
	}

	public function testMagicRedirect(): void
	{
		$_SERVER['REQUEST_METHOD'] = Router::GET;
		$_SERVER['HTTP_COOKIE']    = 'PHPSESSID=' . self::SECRET;

		$this->call($this->createModule(Magic::class), 'rawContent', FoundException::class, ['dest' => 'https://unknown.example/']);

		$this->assertLoggedWithoutSecret('No contact record found, no oWA, redirecting to destination.');
	}

	public function testSlowModuleCreation(): void
	{
		DI::config()->set('system', 'dice_profiler_threshold', 0.000001);

		$router = $this->createStub(Router::class);
		$router->method('getParameters')->willReturn([['HTTP_COOKIE' => 'PHPSESSID=' . self::SECRET, 'MYSQL_PASSWORD' => self::SECRET]]);
		$container = $this->createStub(Container::class);
		$container->method('create')->willReturnCallback(function (string $name) use ($router): object {
			usleep(10);

			return $name === Router::class ? $router : $this->createModule(Token::class);
		});

		$app = App::fromContainer($container);
		foreach (['config' => DI::config(), 'logger' => $this->logger, 'args' => DI::args()] as $property => $value) {
			(new ReflectionProperty($app, $property))->setValue($app, $value);
		}
		(new ReflectionMethod($app, 'createModuleInstance'))->invoke($app, Token::class);

		$this->assertLoggedWithoutSecret('Dice module creation lasts too long.');
	}

	public static function rejectedOAuthRequests(): array
	{
		$client = ['client_id' => self::CLIENT_ID, 'client_secret' => self::SECRET, 'redirect_uri' => self::REDIRECT_URI];

		return [
			'token, password grant'        => [Token::class, 'post', 'Unsupported or missing grant type', $client + ['grant_type' => 'password', 'username' => 'selfcontact', 'password' => self::SECRET]],
			'token, unknown field'         => [Token::class, 'post', 'Unhandled request field', $client + ['grant_type' => 'password', 'password' => self::SECRET]],
			'token, missing client id'     => [Token::class, 'post', 'Incomplete request data', ['client_secret' => self::SECRET]],
			'token, unknown code'          => [Token::class, 'post', 'Code not found, outdated or already used', $client + ['grant_type' => 'authorization_code', 'code' => self::SECRET]],
			'token, wrong redirect uri'    => [Token::class, 'post', 'Application not found', ['redirect_uri' => 'https://other.example/', 'grant_type' => 'authorization_code'] + $client],
			'revoke, unknown client'       => [Revoke::class, 'post', 'Unknown client', ['client_secret' => self::SECRET . '-wrong', 'token' => self::SECRET] + $client],
			'authorize, no response type'  => [Authorize::class, 'rawContent', 'Unsupported or missing response type', $client],
			'authorize, missing client id' => [Authorize::class, 'rawContent', 'Incomplete request data', ['response_type' => 'code', 'client_secret' => self::SECRET]],
			'authorize, unknown client id' => [Authorize::class, 'rawContent', 'An application could not be fetched.', ['response_type' => 'code', 'client_id' => 'unknown'] + $client],
		];
	}

	#[DataProvider('rejectedOAuthRequests')]
	public function testRejectedOAuthRequest(string $class, string $method, string $message, array $request): void
	{
		DI::dba()->insert('application', [
			'client_id'     => self::CLIENT_ID,
			'client_secret' => self::SECRET,
			'name'          => 'Logging client',
			'redirect_uri'  => self::REDIRECT_URI,
			'scopes'        => 'read',
			'read'          => true,
			'write'         => false,
			'follow'        => false,
			'push'          => false,
		]);

		$_REQUEST = $request;
		$this->call($this->createModule($class), $method, EarlyExitException::class, $request);

		$this->assertLoggedWithoutSecret($message, self::BELOW_DEFAULT_LEVEL);
	}

	public function testUnknownBearerToken(): void
	{
		$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . self::SECRET;

		self::assertSame([], OAuth::getCurrentApplicationToken());

		$this->assertLoggedWithoutSecret('Token not found');
	}

	/** @param class-string<BaseModule> $class */
	private function createModule(string $class): BaseModule
	{
		$appHelper = $this->createStub(AppHelper::class);
		$appHelper->method('redirect')->willReturnCallback(function (string $to): never {
			throw new FoundException($to);
		});

		return DI::getDice()->create($class, [$appHelper, $_SERVER, []]);
	}

	/** @param class-string<\Throwable> $expected */
	private function call(ICanHandleRequests $module, string $method, string $expected, array $request = []): void
	{
		try {
			(new ReflectionMethod($module, $method))->invoke($module, $request);
		} catch (\Throwable $exception) {
			self::assertInstanceOf($expected, $exception, (string) $exception);
			return;
		}

		self::fail('Expected ' . $expected);
	}

	private function contextOf(string $message): array
	{
		foreach ($this->logger->records as $record) {
			if ($record['message'] === $message) {
				return $record['context'];
			}
		}

		self::fail('"' . $message . '" was not logged, only: ' . implode(', ', array_column($this->logger->records, 'message')));
	}

	/** @param string[] $ignoredLevels */
	private function assertLoggedWithoutSecret(string $message, array $ignoredLevels = []): void
	{
		$this->contextOf($message);

		foreach ($this->logger->records as $record) {
			if (!in_array($record['level'], $ignoredLevels)) {
				self::assertStringNotContainsString(self::SECRET, $record['message'] . print_r($record['context'], true), $record['message']);
			}
		}
	}
}
