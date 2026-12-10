<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Core;

use Dice\Dice;
use Friendica\Base\Config\ValueObject\Cache;
use Friendica\Delivery\Maintenance\Installer;
use Friendica\Base\L10n\L10n;
use Friendica\DI;
use Friendica\Base\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Test\MockedTestCase;
use Friendica\Test\Util\VFSTrait;
use Mockery;
use Mockery\MockInterface;
use phpmock\phpunit\PHPMock;

class InstallerTest extends MockedTestCase
{
	use VFSTrait;
	use PHPMock;

	/**
	 * @var L10n|MockInterface
	 */
	private $l10nMock;
	/**
	 * @var Dice&MockInterface
	 */
	private $dice;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setUpVfsDir();

		$this->l10nMock = Mockery::mock(L10n::class);

		$this->dice = Mockery::mock(Dice::class)->makePartial();
		$this->dice = $this->dice->addRules(include __DIR__ . '/../../../static/dependencies.config.php');

		$this->dice->shouldReceive('create')
				   ->with(L10n::class)
				   ->andReturn($this->l10nMock);

		DI::init($this->dice, true);
	}

	public static function tearDownAfterClass(): void
	{
		// Reset mocking
		global $phpMock;
		$phpMock = [];

		parent::tearDownAfterClass();
	}

	private function mockL10nT(string $text, $times = null)
	{
		$this->l10nMock->shouldReceive('t')->with($text)->andReturn($text)->times($times);
	}

	/**
	 * Mocking the DI::l10n()->t() calls for the function checks
	 *
	 * @param bool $disableTimes if true, the L10, which are just created in case of an error, will be set to false (because the check will succeed)
	 */
	private function mockFunctionL10TCalls(bool $disableTimes = false)
	{
		$this->mockL10nT('Apache mod_rewrite module', 1);
		$this->mockL10nT('PDO or MySQLi PHP module', 1);
		$this->mockL10nT('IntlChar PHP module', 1);
		$this->mockL10nT('Error: The IntlChar module is not installed.', $disableTimes ? 0 : 1);
		$this->mockL10nT('libCurl PHP module', 1);
		$this->mockL10nT('Error: libCURL PHP module required but not installed.', 1);
		$this->mockL10nT('XML PHP module', 1);
		$this->mockL10nT('GD graphics PHP module', 1);
		$this->mockL10nT('Error: GD graphics PHP module with JPEG support required but not installed.', 1);
		$this->mockL10nT('OpenSSL PHP module', 1);
		$this->mockL10nT('Error: openssl PHP module required but not installed.', 1);
		$this->mockL10nT('Sodium PHP module', 1);
		$this->mockL10nT('Error: Sodium PHP module required but not installed.', 1);
		$this->mockL10nT('mb_string PHP module', 1);
		$this->mockL10nT('Error: mb_string PHP module required but not installed.', 1);
		$this->mockL10nT('iconv PHP module', 1);
		$this->mockL10nT('Error: iconv PHP module required but not installed.', 1);
		$this->mockL10nT('POSIX PHP module', 1);
		$this->mockL10nT('Error: POSIX PHP module required but not installed.', 1);
		$this->mockL10nT('JSON PHP module', 1);
		$this->mockL10nT('Error: JSON PHP module required but not installed.', 1);
		$this->mockL10nT('File Information PHP module', 1);
		$this->mockL10nT('Error: File Information PHP module required but not installed.', 1);
		$this->mockL10nT('GNU Multiple Precision PHP module', 1);
		$this->mockL10nT('Error: GNU Multiple Precision PHP module required but not installed.', 1);
		$this->mockL10nT('IDN Functions PHP module', 1);
		$this->mockL10nT('Error: IDN Functions PHP module required but not installed.', 1);
		$this->mockL10nT('Program execution functions', 1);
		$this->mockL10nT('Error: Program execution functions (proc_open) required but not enabled.', 1);
	}

	private function assertCheckExist($position, $title, $help, $status, $required, $assertionArray)
	{
		$exptected = [
			'title'     => $title,
			'status'    => $status,
			'required'  => $required,
			'error_msg' => null,
			'help'      => $help,
		];

		self::assertArrayHasKey($position, $assertionArray);
		self::assertEquals($exptected, $assertionArray[$position]);
	}

	public static function getCheckKeysData(): array
	{
		return [
			'openssl_pkey_new does not exist' => ['openssl_pkey_new', false],
			'openssl_pkey_new does exists'    => ['openssl_pkey_new', true],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('getCheckKeysData')]
	public function testCheckKeys($function, $expected): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) use ($function, $expected) {
			if ($function_name === $function) {
				return $expected;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->l10nMock->shouldReceive('t')->andReturnUsing(fn ($args) => $args);

		$install = new Installer();
		self::assertSame($expected, $install->checkKeys());
	}

	public function testCheckFunctionsWithoutIntlChar(): void
	{
		$class_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'class_exists');
		$class_exists->expects($this->atLeastOnce())->willReturnCallback(function ($class_name) {
			if ($class_name === 'IntlChar') {
				return false;
			}
			return call_user_func_array(\class_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls();

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			2,
			'IntlChar PHP module',
			'Error: The IntlChar module is not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutCurlInit(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'curl_init') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			4,
			'libCurl PHP module',
			'Error: libCURL PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutImagecreateformjpeg(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'imagecreatefromjpeg') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			5,
			'GD graphics PHP module',
			'Error: GD graphics PHP module with JPEG support required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutOpensslpublicencrypt(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'openssl_public_encrypt') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			6,
			'OpenSSL PHP module',
			'Error: openssl PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutSodium(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'sodium_crypto_sign_verify_detached') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			7,
			'Sodium PHP module',
			'Error: Sodium PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutMbStrlen(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'mb_strlen') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			8,
			'mb_string PHP module',
			'Error: mb_string PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutIconvStrlen(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'iconv_strlen') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			9,
			'iconv PHP module',
			'Error: iconv PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutPosixkill(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'posix_kill') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			10,
			'POSIX PHP module',
			'Error: POSIX PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutProcOpen(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'proc_open') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			11,
			'Program execution functions',
			'Error: Program execution functions (proc_open) required but not enabled.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutJsonEncode(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'json_encode') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			12,
			'JSON PHP module',
			'Error: JSON PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutFinfoOpen(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'finfo_open') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			13,
			'File Information PHP module',
			'Error: File Information PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctionsWithoutGmpStrval(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'gmp_strval') {
				return false;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertFalse($install->checkFunctions());
		self::assertCheckExist(
			14,
			'GNU Multiple Precision PHP module',
			'Error: GNU Multiple Precision PHP module required but not installed.',
			false,
			true,
			$install->getChecks(),
		);
	}

	public function testCheckFunctions(): void
	{
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if (in_array(
				$function_name,
				[
					'curl_init',
					'imagecreatefromjpeg',
					'openssl_public_encrypt',
					'sodium_crypto_sign_verify_detached',
					'mb_strlen',
					'iconv_strlen',
					'posix_kill',
					'json_encode',
					'finfo_open',
					'gmp_strval',
				],
			)) {
				return true;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->mockFunctionL10TCalls(true);

		$install = new Installer();
		self::assertTrue($install->checkFunctions());
	}

	public function testCheckLocalIni(): void
	{
		$this->l10nMock->shouldReceive('t')->andReturnUsing(fn ($args) => $args);

		self::assertTrue($this->root->hasChild('config/local.config.php'));

		$install = new Installer();
		self::assertTrue($install->checkLocalIni());

		$this->delConfigFile('local.config.php');

		self::assertFalse($this->root->hasChild('config/local.config.php'));

		$install = new Installer();
		self::assertTrue($install->checkLocalIni());
	}

	public function testCheckHtAccessFail(): void
	{
		// Mocking that we can use CURL
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'curl_init') {
				return true;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->l10nMock->shouldReceive('t')->andReturnUsing(fn ($args) => $args);

		// Mocking the CURL Response
		$IHTTPResult = Mockery::mock(ICanHandleHttpResponses::class);
		$IHTTPResult
			->shouldReceive('getReturnCode')
			->andReturn('404');
		$IHTTPResult
			->shouldReceive('getRedirectUrl')
			->andReturn('');
		$IHTTPResult
			->shouldReceive('getError')
			->andReturn('test Error');

		// Mocking the CURL Request
		$networkMock = Mockery::mock(ICanSendHttpRequests::class);
		$networkMock
			->shouldReceive('get')
			->with('https://test/install/testrewrite')
			->andReturn($IHTTPResult);
		$networkMock
			->shouldReceive('get')
			->with('http://test/install/testrewrite')
			->andReturn($IHTTPResult);

		$this->dice->shouldReceive('create')
			 ->with(ICanSendHttpRequests::class)
			 ->andReturn($networkMock);

		DI::init($this->dice, true);

		$install = new Installer();

		self::assertFalse($install->checkHtAccess('https://test'));
		self::assertSame('test Error', $install->getChecks()[0]['error_msg']['msg']);
	}

	public function testCheckHtAccessWork(): void
	{
		// Mocking that we can use CURL
		$function_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'function_exists');
		$function_exists->expects($this->atLeastOnce())->willReturnCallback(function ($function_name) {
			if ($function_name === 'curl_init') {
				return true;
			}
			return call_user_func_array(\function_exists(...), func_get_args());
		});

		$this->l10nMock->shouldReceive('t')->andReturnUsing(fn ($args) => $args);

		// Mocking the failed CURL Response
		$IHTTPResultF = Mockery::mock(ICanHandleHttpResponses::class);
		$IHTTPResultF
			->shouldReceive('getReturnCode')
			->andReturn('404');

		// Mocking the working CURL Response
		$IHTTPResultW = Mockery::mock(ICanHandleHttpResponses::class);
		$IHTTPResultW
			->shouldReceive('getReturnCode')
			->andReturn('204');

		// Mocking the CURL Request
		$networkMock = Mockery::mock(ICanSendHttpRequests::class);
		$networkMock
			->shouldReceive('get')
			->with('https://test/install/testrewrite')
			->andReturn($IHTTPResultF);
		$networkMock
			->shouldReceive('get')
			->with('http://test/install/testrewrite')
			->andReturn($IHTTPResultW);

		$this->dice->shouldReceive('create')
				   ->with(ICanSendHttpRequests::class)
				   ->andReturn($networkMock);

		DI::init($this->dice, true);

		$install = new Installer();

		self::assertTrue($install->checkHtAccess('https://test'));
	}

	public function testImagickNotInstalled(): void
	{
		$class_exists = $this->getFunctionMock('Friendica\Delivery\Maintenance', 'class_exists');
		$class_exists->expects($this->atLeastOnce())->willReturnCallback(function ($class_name) {
			if ($class_name === 'Imagick') {
				return false;
			}
			return call_user_func_array(\class_exists(...), func_get_args());
		});
		$this->mockL10nT('ImageMagick PHP extension is not installed');

		$install = new Installer();

		// even there is no supported type, Imagick should return true (because it is not required)
		self::assertTrue($install->checkImagick());
		self::assertCheckExist(
			0,
			'ImageMagick PHP extension is not installed',
			'',
			false,
			false,
			$install->getChecks(),
		);
	}

	/**
	 * Separate process, because php-mock can't mock functions which were already called in the namespace (e.g. by the APCu cache tests).
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	public function testAPCuNotAvailable(): void
	{
		$this->getFunctionMock('Friendica\Base\Cache\Type', 'extension_loaded')->expects($this->atLeastOnce())->willReturn(false);
		$this->mockL10nT('APCu PHP extension is not available (optional, only needed for the "apcu" cache driver)', 1);

		$install = new Installer();
		$install->checkAPCu();

		// APCu is optional, so the check must not be required
		self::assertCheckExist(
			0,
			'APCu PHP extension is not available (optional, only needed for the "apcu" cache driver)',
			'',
			false,
			false,
			$install->getChecks(),
		);
	}

	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	public function testAPCuAvailable(): void
	{
		$this->getFunctionMock('Friendica\Base\Cache\Type', 'extension_loaded')->expects($this->atLeastOnce())->willReturn(true);
		$this->getFunctionMock('Friendica\Base\Cache\Type', 'ini_get')->expects($this->atLeastOnce())->willReturn('1');
		$this->getFunctionMock('Friendica\Base\Cache\Type', 'phpversion')->expects($this->atLeastOnce())->willReturn('5.1.24');
		$this->mockL10nT('APCu PHP extension is available', 1);

		$install = new Installer();
		$install->checkAPCu();

		self::assertCheckExist(
			0,
			'APCu PHP extension is available',
			'',
			true,
			false,
			$install->getChecks(),
		);
	}

	/**
	 * Test the setup of the config cache for installation
	 */
	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testSetUpCache(): void
	{
		$this->l10nMock->shouldReceive('t')->andReturnUsing(fn ($args) => $args);

		$install     = new Installer();
		$configCache = Mockery::mock(Cache::class);
		$configCache->shouldReceive('set')->with('config', 'php_path', Mockery::any())->once();
		$configCache->shouldReceive('set')->with('system', 'basepath', '/test/')->once();

		$install->setUpCache($configCache, '/test/');
	}
}
