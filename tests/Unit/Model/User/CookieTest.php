<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Model\User;

use Friendica\App\BaseURL;
use Friendica\App\Request;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Model\User\Cookie;
use Friendica\Test\Util\StaticCookie;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class CookieTest extends TestCase
{
	/** @var BaseURL&Stub */
	private $baseUrl;

	public const SERVER_ARRAY = ['REMOTE_ADDR' => '1.2.3.4'];

	protected function setUp(): void
	{
		StaticCookie::clearStatic();

		parent::setUp();

		$this->baseUrl = $this->createStub(BaseURL::class);
		$this->baseUrl->method('getScheme')->willReturn('https');
	}

	protected function tearDown(): void
	{
		StaticCookie::clearStatic();

		parent::tearDown();
	}

	private function createConfig(int|string $privateKey, int|string $lifetime = '7'): IManageConfigValues
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(fn (string $cat, string $key): int|string => match ([$cat, $key]) {
			['system', 'site_prvkey']          => $privateKey,
			['system', 'auth_cookie_lifetime'] => $lifetime,
			['proxy', 'trusted_proxies']       => '',
			['proxy', 'forwarded_for_headers'] => Request::DEFAULT_FORWARD_FOR_HEADER,
			default                            => self::fail('Unexpected call'),
		});

		return $config;
	}

	/**
	 * Test if we can create a basic cookie instance
	 */
	public function testInstance(): void
	{
		$config = $this->createConfig('1235');

		$request = new Request($config, static::SERVER_ARRAY);

		$cookie = new Cookie($request, $config, $this->baseUrl);
		self::assertInstanceOf(Cookie::class, $cookie); // @phpstan-ignore staticMethod.alreadyNarrowedType
	}

	public static function dataGet()
	{
		return [
			'default' => [
				'cookieData' => [
					Cookie::NAME => json_encode([
						'uid'  => -1,
						'hash' => 12345,
						'ip'   => '127.0.0.1',
					]),
				],
				'hasValues' => true,
				'uid'       => -1,
				'hash'      => 12345,
				'ip'        => '127.0.0.1',
			],
			'missing' => [
				'cookieData' => [

				],
				'hasValues' => false,
				'uid'       => null,
				'hash'      => null,
				'ip'        => null,
			],
			'invalid' => [
				'cookieData' => [
					Cookie::NAME => 'test',
				],
				'hasValues' => false,
				'uid'       => null,
				'hash'      => null,
				'ip'        => null,
			],
			'incomplete' => [
				'cookieData' => [
					Cookie::NAME => json_encode([
						'uid'  => -1,
						'hash' => 12345,
					]),
				],
				'hasValues' => true,
				'uid'       => -1,
				'hash'      => 12345,
				'ip'        => null,
			],
		];
	}

	/**
	 * Test the get() method of the cookie class
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataGet')]
	public function testGet(array $cookieData, bool $hasValues, $uid, $hash, $ip): void
	{
		$config = $this->createConfig('1235');

		$request = new Request($config, static::SERVER_ARRAY);

		$cookie = new Cookie($request, $config, $this->baseUrl, $cookieData);
		self::assertInstanceOf(Cookie::class, $cookie); // @phpstan-ignore staticMethod.alreadyNarrowedType

		if (isset($uid)) {
			self::assertEquals($uid, $cookie->get('uid'));
		} else {
			self::assertNull($cookie->get('uid'));
		}
		if (isset($hash)) {
			self::assertEquals($hash, $cookie->get('hash'));
		} else {
			self::assertNull($cookie->get('hash'));
		}
		if (isset($ip)) {
			self::assertEquals($ip, $cookie->get('ip'));
		} else {
			self::assertNull($cookie->get('ip'));
		}
	}

	public static function dataCheck()
	{
		return [
			'default' => [
				'serverPrivateKey' => 'serverkey',
				'userPrivateKey'   => 'userkey',
				'password'         => 'test',
				'assertHash'       => 'e9b4eb16275a2907b5659d22905b248221d0517dde4a9d5c320b8fe051b1267b',
				'assertTrue'       => true,
			],
			'emptyUser' => [
				'serverPrivateKey' => 'serverkey',
				'userPrivateKey'   => '',
				'password'         => '',
				'assertHash'       => '',
				'assertTrue'       => false,
			],
			'invalid' => [
				'serverPrivateKey' => 'serverkey',
				'userPrivateKey'   => 'bla',
				'password'         => 'nope',
				'assertHash'       => 'real wrong!',
				'assertTrue'       => false,
			],
		];
	}

	/**
	 * Test the check() method of the cookie class
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataCheck')]
	public function testCheck(string $serverPrivateKey, string $userPrivateKey, string $password, string $assertHash, bool $assertTrue): void
	{
		$config = $this->createConfig($serverPrivateKey);

		$request = new Request($config, static::SERVER_ARRAY);

		$cookie = new Cookie($request, $config, $this->baseUrl);
		self::assertInstanceOf(Cookie::class, $cookie); // @phpstan-ignore staticMethod.alreadyNarrowedType

		self::assertEquals($assertTrue, $cookie->comparePrivateDataHash($assertHash, $password, $userPrivateKey));
	}

	public static function dataSet()
	{
		return [
			'default' => [
				'serverKey'   => 23,
				'uid'         => 0,
				'password'    => '234',
				'privateKey'  => '124',
				'assertHash'  => 'b657a15cfe7ed1f7289c9aa51af14a9a26c966f4ddd74e495fba103d8e872a39',
				'remoteIp'    => '0.0.0.0',
				'serverArray' => [],
			],
			'withServerArray' => [
				'serverKey'   => 23,
				'uid'         => 0,
				'password'    => '234',
				'privateKey'  => '124',
				'assertHash'  => 'b657a15cfe7ed1f7289c9aa51af14a9a26c966f4ddd74e495fba103d8e872a39',
				'remoteIp'    => '1.2.3.4',
				'serverArray' => ['REMOTE_ADDR' => '1.2.3.4',],
			],
		];
	}

	public function assertCookie($uid, $hash, $remoteIp)
	{
		self::assertArrayHasKey(Cookie::NAME, StaticCookie::$_COOKIE);

		$data = json_decode((string) StaticCookie::$_COOKIE[Cookie::NAME]);

		self::assertIsObject($data);
		self::assertTrue(property_exists($data, 'uid'));
		self::assertEquals($uid, $data->uid);
		self::assertTrue(property_exists($data, 'hash'));
		self::assertEquals($hash, $data->hash);
		self::assertTrue(property_exists($data, 'ip'));
		self::assertEquals($remoteIp, $data->ip);

		self::assertLessThanOrEqual(time() + Cookie::DEFAULT_EXPIRE * 24 * 60 * 60, StaticCookie::$_EXPIRE);
	}

	/**
	 * Test the set() method of the cookie class
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataSet')]
	public function testSet($serverKey, $uid, $password, $privateKey, $assertHash, $remoteIp, $serverArray): void
	{
		$config = $this->createConfig($serverKey, Cookie::DEFAULT_EXPIRE);

		$request = new Request($config, $serverArray);

		$cookie = new StaticCookie($request, $config, $this->baseUrl);
		self::assertInstanceOf(Cookie::class, $cookie); // @phpstan-ignore staticMethod.alreadyNarrowedType

		$cookie->setMultiple([
			'uid'  => $uid,
			'hash' => $assertHash,
		]);

		self::assertCookie($uid, $assertHash, $remoteIp);
	}

	/**
	 * Test the set() method of the cookie class
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataSet')]
	public function testDoubleSet($serverKey, $uid, $password, $privateKey, $assertHash, $remoteIp, $serverArray): void
	{
		$config = $this->createConfig($serverKey, Cookie::DEFAULT_EXPIRE);

		$request = new Request($config, $serverArray);

		$cookie = new StaticCookie($request, $config, $this->baseUrl, $serverArray);
		self::assertInstanceOf(Cookie::class, $cookie); // @phpstan-ignore staticMethod.alreadyNarrowedType

		$cookie->set('uid', $uid);
		$cookie->set('hash', $assertHash);

		self::assertCookie($uid, $assertHash, $remoteIp);
	}

	/**
	 * Test the clear() method of the cookie class
	 */
	public function testClear(): void
	{
		StaticCookie::$_COOKIE = [
			Cookie::NAME => 'test',
		];

		$config = $this->createConfig(24, Cookie::DEFAULT_EXPIRE);

		$request = new Request($config, static::SERVER_ARRAY);

		$cookie = new StaticCookie($request, $config, $this->baseUrl);
		self::assertInstanceOf(Cookie::class, $cookie); // @phpstan-ignore staticMethod.alreadyNarrowedType

		self::assertEquals('test', StaticCookie::$_COOKIE[Cookie::NAME]);
		self::assertEquals(null, StaticCookie::$_EXPIRE);

		$cookie->clear();

		self::assertSame('', StaticCookie::$_COOKIE[Cookie::NAME]); // @phpstan-ignore staticMethod.impossibleType
		self::assertEquals(-3600, StaticCookie::$_EXPIRE);
	}
}
