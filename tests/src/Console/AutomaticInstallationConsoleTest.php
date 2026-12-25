<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Console;

use Friendica\Delivery\Console\AutomaticInstallation;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Config\ValueObject\Cache;
use Friendica\Delivery\Maintenance\Installer;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Database\Database;
use Friendica\DI;
use Friendica\Test\ConsoleTestCase;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;

class AutomaticInstallationConsoleTest extends ConsoleTestCase
{
	private Cache $configCache;

	/**
	 * @var \PHPUnit\Framework\MockObject\MockObject&\Friendica\Base\Config\Capability\IManageConfigValues
	 */
	private \PHPUnit\Framework\MockObject\MockObject $configMock;

	/**
	 * @var \PHPUnit\Framework\MockObject\Stub&\Friendica\Base\Database\Database
	 */
	private \PHPUnit\Framework\MockObject\Stub $dba;

	/**
	 * @var \PHPUnit\Framework\MockObject\MockObject&\Dice\Dice
	 */
	private \PHPUnit\Framework\MockObject\MockObject $dice;

	/**
	 * @var \PHPUnit\Framework\MockObject\MockObject&\Friendica\Delivery\Maintenance\Installer
	 */
	private \PHPUnit\Framework\MockObject\MockObject $installerMock;

	private vfsStreamDirectory $root;

	public function setUp(): void
	{
		parent::setUp();

		// Inline VFSTrait setup
		$structure = [
			'config'  => [],
			'bin'     => [],
			'static'  => [],
			'test'    => [],
			'logs'    => [],
			'config2' => [],
		];
		$this->root = vfsStream::setup('friendica', 0777, $structure);
		$staticDir  = $this->root->getChild('static');
		$configDir  = $this->root->getChild('config');
		self::assertInstanceOf(vfsStreamDirectory::class, $staticDir);
		self::assertInstanceOf(vfsStreamDirectory::class, $configDir);
		$projectRoot = dirname(__DIR__, 3);
		$staticFiles = [
			'static' . DIRECTORY_SEPARATOR . 'dbstructure.config.php',
			'static' . DIRECTORY_SEPARATOR . 'dbview.config.php',
			'static' . DIRECTORY_SEPARATOR . 'defaults.config.php',
			'static' . DIRECTORY_SEPARATOR . 'settings.config.php',
		];
		foreach ($staticFiles as $source) {
			$file = $projectRoot . DIRECTORY_SEPARATOR . $source;
			if (file_exists($file)) {
				$parts          = explode(DIRECTORY_SEPARATOR, $source);
				$targetFileName = end($parts);
				vfsStream::newFile($targetFileName)
					->at($staticDir)
					->setContent(file_get_contents($file));
			}
		}
		$modFile = $projectRoot . DIRECTORY_SEPARATOR . 'mods' . DIRECTORY_SEPARATOR . 'local.config.ci.php';
		if (file_exists($modFile)) {
			vfsStream::newFile('local.config.php')
				->at($configDir)
				->setContent(file_get_contents($modFile));
		}

		if ($this->root->hasChild('config' . DIRECTORY_SEPARATOR . 'local.config.php')) {
			$configDir->removeChild('local.config.php');
		}

		$l10nMock = $this->createMock(L10n::class);
		$l10nMock->method('t')->willReturnArgument(0);

		$this->dice = $this->getMockBuilder(\Dice\Dice::class)
			->onlyMethods(['create'])
			->getMock();
		$themeHelperMock = $this->createStub(\Friendica\Delivery\Theme\ThemeHelper::class);
		$this->dice->method('create')
			->willReturnCallback(fn (string $name): \PHPUnit\Framework\MockObject\Stub => $name === \Friendica\Delivery\Theme\ThemeHelper::class ? $themeHelperMock : $l10nMock);

		DI::init($this->dice, true);

		$this->configCache = new Cache(hidePasswordOutput: false);
		$this->configCache->set('system', 'basepath', $this->root->url());
		$this->configCache->set('config', 'php_path', trim(shell_exec('which php')));
		$this->configCache->set('system', 'theme', 'smarty3');

		$this->configMock = $this->createMock(IManageConfigValues::class);
		$this->configMock->method('set')->willReturnCallback(function ($cat, $key, $value) {
			if ($key !== 'basepath') {
				return $this->configCache->set($cat, $key, $value);
			} else {
				return true;
			}
		});
		$this->configMock->method('get')->willReturnCallback(fn ($cat, $key) => $this->configCache->get($cat, $key));

		$this->dba = $this->createStub(Database::class);

		// Clear environment variables that might leak from the container
		putenv('FRIENDICA_URL');
		putenv('FRIENDICA_PHP_PATH');
		putenv('FRIENDICA_BASE_PATH');
		putenv('FRIENDICA_ADMIN_MAIL');
		putenv('FRIENDICA_TZ');
		putenv('FRIENDICA_LANG');
		putenv('MYSQL_HOST');
		putenv('MYSQL_PORT');
		putenv('MYSQL_DATABASE');
		putenv('MYSQL_USERNAME');
		putenv('MYSQL_PASSWORD');
		putenv('MYSQL_SOCKET');
		putenv('MYSQL_USER');

		$this->installerMock = $this->createMock(Installer::class);
		$this->installerMock->method('setUpCache')->willReturn(null);
		$this->installerMock->method('resetChecks')->willReturn(null);
		$this->installerMock->method('checkFunctions')->willReturn(true);
		$this->installerMock->method('checkImagick')->willReturn(true);
		$this->installerMock->method('checkLocalIni')->willReturn(true);
		$this->installerMock->method('checkSmarty3')->willReturn(true);
		$this->installerMock->method('checkKeys')->willReturn(true);
		$this->installerMock->method('checkPHP')->willReturn(true);
		$this->installerMock->method('getPHPPath')->willReturn(trim(shell_exec('which php')));
		$this->installerMock->method('installDatabase')->willReturn(true);
		$this->installerMock->method('createConfig')->willReturnCallback(function (Cache $configCache) {
			$basepath = $configCache->get('system', 'basepath');
			if ($basepath) {
				$dir = $basepath . DIRECTORY_SEPARATOR . 'config';
				if (!is_dir($dir)) {
					@mkdir($dir, 0777, true);
				}
				file_put_contents($dir . DIRECTORY_SEPARATOR . 'local.config.php', '');
				return true;
			}
			return false;
		});
	}

	/**
	 * Returns the dataset for each automatic installation test
	 *
	 * @return array the dataset
	 */
	public static function dataInstaller()
	{
		return [
			'empty' => [
				'data' => [
					'database' => [
						'hostname' => '',
						'username' => '',
						'password' => '',
						'database' => '',
						'port'     => '',
					],
					'config' => [
						'php_path'    => '',
						'hostname'    => 'friendica.local',
						'admin_email' => '',
					],
					'system' => [
						'basepath'         => '',
						'url'              => 'http://friendica.local',
						'ssl_policy'       => 0,
						'default_timezone' => '',
						'language'         => '',
					],
				],
			],
			'normal' => [
				'data' => [
					'database' => [
						'hostname' => 'testhost',
						'port'     => 3306,
						'username' => 'friendica',
						'password' => 'a password',
						'database' => 'database',
					],
					'config' => [
						'php_path'    => '',
						'hostname'    => 'friendica.local',
						'admin_email' => 'admin@philipp.info',
					],
					'system' => [
						'url'              => 'http://friendica.local/test/it',
						'basepath'         => '',
						'ssl_policy'       => '2',
						'default_timezone' => 'en',
						'language'         => 'Europe/Berlin',
					],
				],
			],
			'special' => [
				'data' => [
					'database' => [
						'hostname' => 'testhost.new.domain',
						'port'     => 3341,
						'username' => 'fr"§%ica',
						'password' => '$%\"gse',
						'database' => 'db',
					],
					'config' => [
						'php_path'    => '',
						'hostname'    => 'friendica.local',
						'admin_email' => 'admin@philipp.info',
					],
					'system' => [
						'url'              => 'https://friendica.local/test/it',
						'basepath'         => '',
						'ssl_policy'       => '1',
						'default_timezone' => 'en',
						'language'         => 'Europe/Berlin',
					],
				],
			],
		];
	}

	/**
	 * Test the automatic installation without any parameter/setting
	 * Should stuck because of missing hostname
	 */
	public function testEmpty(): void
	{
		$console = $this->createConsole();

		$txt = $this->dumpExecute($console);

		self::assertStuckURL($txt);
	}

	/**
	 * Test the automatic installation without any parameter/setting
	 * except URL
	 */
	public function testEmptyWithURL(): void
	{
		$this->installerMock->expects(self::exactly(1))
			->method('checkDB')
			->willReturn(true);
		$this->installerMock->expects(self::exactly(1))
			->method('installDatabase')
			->willReturn(true);

		$console = $this->createConsole();
		$console->setOption('url', 'http://friendica.local');

		$txt = $this->dumpExecute($console);

		self::assertFinished($txt, true, false);
		self::assertTrue($this->root->hasChild('config' . DIRECTORY_SEPARATOR . 'local.config.php'));

		self::assertConfig(['config' => ['hostname' => 'friendica.local'], 'system' => ['url' => 'http://friendica.local', 'ssl_policy' => 0, 'urlPath' => '']], false, true, true, true);
	}

	/**
	 * Test the automatic installation with a prepared config file
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataInstaller')]
	public function testWithConfig(array $data): void
	{
		$this->installerMock->expects(self::exactly(1))
			->method('checkDB')
			->willReturn(true);
		$this->installerMock->expects(self::exactly(1))
			->method('installDatabase')
			->willReturn(true);

		$conf = function ($cat, $key) use ($data) {
			if ($cat == 'database' && $key == 'hostname' && !empty($data['database']['port'])) {
				return $data[$cat][$key] . ':' . $data['database']['port'];
			}
			return $data[$cat][$key];
		};

		$config = <<<CONF
<?php

// Local configuration

// If you're unsure about what any of the config keys below do, please check the static/defaults.config.php for detailed
// documentation of their data type and behavior.

return [
	'database' => [
		'hostname' => '{$conf('database', 'hostname')}',
		'username' => '{$conf('database', 'username')}',
		'password' => '{$conf('database', 'password')}',
		'database' => '{$conf('database', 'database')}',
		'charset' => 'utf8mb4',
		'pdo_emulate_prepares' => false,
	],

	// ****************************************************************
	// The configuration below will be overruled by the admin panel.
	// Changes made below will only have an effect if the database does
	// not contain any configuration for the friendica system.
	// ****************************************************************

	'config' => [
		'admin_email' => '{$conf('config', 'admin_email')}',
		'hostname' => '{$conf('config', 'hostname')}',
		'sitename' => 'Friendica Social Network',
		'register_policy' => \Friendica\Delivery\Module\Register::OPEN,
		'register_text' => '',
	],
	'system' => [
		'basepath' => '{$conf('system', 'basepath')}',
		'url' => '{$conf('system', 'url')}',
		'ssl_policy' => '{$conf('system', 'ssl_policy')}',
		'default_timezone' => '{$conf('system', 'default_timezone')}',
		'language' => '{$conf('system', 'language')}',
	],
];
CONF;

		vfsStream::newFile('prepared.config.php')
			->at($this->root)
			->setContent($config);

		$console = $this->createConsole();
		$console->setOption('f', $this->root->url() . '/prepared.config.php');

		$txt = $this->dumpExecute($console);

		self::assertFinishedWithConfigFile($txt, $this->root->url() . '/prepared.config.php');

		self::assertTrue($this->root->hasChild('config' . DIRECTORY_SEPARATOR . 'local.config.php'));
		self::assertEquals($config, file_get_contents($this->root->getChild('config' . DIRECTORY_SEPARATOR . 'local.config.php')->url()));

		self::assertConfig($data, true, false, false);
		self::assertConfigEntry('config', 'hostname', $data);
	}

	/**
	 * Test the automatic installation with environment variables
	 * Includes saving the DB credentials to the file
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataInstaller')]
	public function testWithEnvironmentAndSave(array $data): void
	{
		$this->installerMock->expects(self::exactly(1))
			->method('checkDB')
			->willReturn(true);
		$this->installerMock->expects(self::exactly(1))
			->method('installDatabase')
			->willReturn(true);

		self::assertTrue(putenv('MYSQL_HOST=' . $data['database']['hostname']));
		self::assertTrue(putenv('MYSQL_PORT=' . $data['database']['port']));
		self::assertTrue(putenv('MYSQL_DATABASE=' . $data['database']['database']));
		self::assertTrue(putenv('MYSQL_USERNAME=' . $data['database']['username']));
		self::assertTrue(putenv('MYSQL_PASSWORD=' . $data['database']['password']));

		self::assertTrue(putenv('FRIENDICA_HOSTNAME=' . $data['config']['hostname']));
		self::assertTrue(putenv('FRIENDICA_BASE_PATH=' . $data['system']['basepath']));
		self::assertTrue(putenv('FRIENDICA_URL=' . $data['system']['url']));
		self::assertTrue(putenv('FRIENDICA_PHP_PATH=' . $data['config']['php_path']));
		self::assertTrue(putenv('FRIENDICA_ADMIN_MAIL=' . $data['config']['admin_email']));
		self::assertTrue(putenv('FRIENDICA_TZ=' . $data['system']['default_timezone']));
		self::assertTrue(putenv('FRIENDICA_LANG=' . $data['system']['language']));

		$console = $this->createConsole();
		$console->setOption('savedb', true);

		$txt = $this->dumpExecute($console);

		self::assertFinished($txt, true);
		self::assertConfig($data, true, true, false, true);
	}

	/**
	 * Test the automatic installation with environment variables
	 * Don't save the db credentials to the file
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataInstaller')]
	public function testWithEnvironmentWithoutSave(array $data): void
	{
		$this->installerMock->expects(self::exactly(1))
			->method('checkDB')
			->willReturn(true);
		$this->installerMock->expects(self::exactly(1))
			->method('installDatabase')
			->willReturn(true);

		self::assertTrue(putenv('MYSQL_HOST=' . $data['database']['hostname']));
		self::assertTrue(putenv('MYSQL_PORT=' . $data['database']['port']));
		self::assertTrue(putenv('MYSQL_DATABASE=' . $data['database']['database']));
		self::assertTrue(putenv('MYSQL_USERNAME=' . $data['database']['username']));
		self::assertTrue(putenv('MYSQL_PASSWORD=' . $data['database']['password']));

		self::assertTrue(putenv('FRIENDICA_HOSTNAME=' . $data['config']['hostname']));
		self::assertTrue(putenv('FRIENDICA_BASE_PATH=' . $data['system']['basepath']));
		self::assertTrue(putenv('FRIENDICA_URL=' . $data['system']['url']));
		self::assertTrue(putenv('FRIENDICA_PHP_PATH=' . $data['config']['php_path']));
		self::assertTrue(putenv('FRIENDICA_ADMIN_MAIL=' . $data['config']['admin_email']));
		self::assertTrue(putenv('FRIENDICA_TZ=' . $data['system']['default_timezone']));
		self::assertTrue(putenv('FRIENDICA_LANG=' . $data['system']['language']));

		$console = $this->createConsole();

		$txt = $this->dumpExecute($console);

		self::assertFinished($txt, true);
		self::assertConfig($data, false, true, false, true);
	}

	/**
	 * Test the automatic installation with arguments
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataInstaller')]
	public function testWithArguments(array $data): void
	{
		$this->installerMock->expects(self::exactly(1))
			->method('checkDB')
			->willReturn(true);
		$this->installerMock->expects(self::exactly(1))
			->method('installDatabase')
			->willReturn(true);

		$console = $this->createConsole();

		$option = function ($var, $cat, $key) use ($data, $console): void {
			if (!empty($data[$cat][$key])) {
				$console->setOption($var, $data[$cat][$key]);
			}
		};
		$option('dbhost', 'database', 'hostname');
		$option('dbport', 'database', 'port');
		$option('dbuser', 'database', 'username');
		$option('dbpass', 'database', 'password');
		$option('dbdata', 'database', 'database');
		$option('url', 'system', 'url');
		$option('phppath', 'config', 'php_path');
		$option('admin', 'config', 'admin_email');
		$option('tz', 'system', 'default_timezone');
		$option('lang', 'system', 'language');
		$option('basepath', 'system', 'basepath');

		$txt = $this->dumpExecute($console);

		self::assertFinished($txt, true);
		self::assertConfig($data, true, true, true, true);
	}

	/**
	 * Test the automatic installation with a wrong database connection
	 */
	public function testNoDatabaseConnection(): void
	{
		$this->installerMock->expects(self::exactly(1))
			->method('checkDB')
			->willReturn(false);
		$this->installerMock->method('getChecks')->willReturn([
			['title' => 'Could not connect to database.', 'required' => true, 'status' => false, 'help' => ''],
		]);

		$console = $this->createConsole();
		$console->setOption('url', 'http://friendica.local');

		$txt = $this->dumpExecute($console);

		self::assertStuckDB($txt);
		self::assertTrue($this->root->hasChild('config' . DIRECTORY_SEPARATOR . 'local.config.php'));

		self::assertConfig(['config' => ['hostname' => 'friendica.local'], 'system' => ['url' => 'http://friendica.local', 'ssl_policy' => 0]], false, true, false, true);
	}

	public function testGetHelp(): void
	{
		// Usable to purposely fail if new commands are added without taking tests into account
		$theHelp = <<<HELP
Installation - Install Friendica automatically
Synopsis
	bin/console autoinstall [-h|--help|-?] [-v] [-a] [-f]

Description
    Installs Friendica with data based on the local.config.php file or environment variables

Notes
    Not checking .htaccess/URL-Rewrite during CLI installation.

Options
    -h|--help|-?            Show help information
    -v                      Show more debug information.
    -a                      All setup checks are required (except .htaccess)
    -f|--file <config>      prepared config file (e.g. "config/local.config.php" itself) which will override every other config option - except the environment variables)
    -s|--savedb               Save the DB credentials to the file (if environment variables is used)
    -H|--dbhost <host>        The host of the mysql/mariadb database (env MYSQL_HOST)
    -p|--dbport <port>        The port of the mysql/mariadb database (env MYSQL_PORT)
    -s|--dbsocket <socket>    The socket of the mysql/mariadb database (env MYSQL_SOCKET)
    -d|--dbdata <database>    The name of the mysql/mariadb database (env MYSQL_DATABASE)
    -u|--dbuser <username>    The username of the mysql/mariadb database login (env MYSQL_USER or MYSQL_USERNAME)
    -P|--dbpass <password>    The password of the mysql/mariadb database login (env MYSQL_PASSWORD)
    -U|--url <url>            The full base URL of Friendica - f.e. 'https://friendica.local/sub' (env FRIENDICA_URL)
    -B|--phppath <php_path>   The path of the PHP binary (env FRIENDICA_PHP_PATH)
    -b|--basepath <base_path> The basepath of Friendica (env FRIENDICA_BASE_PATH)
    -t|--tz <timezone>        The timezone of Friendica (env FRIENDICA_TZ)
    -L|--lang <language>      The language of Friendica (env FRIENDICA_LANG)

Environment variables
   MYSQL_HOST                  The host of the mysql/mariadb database (mandatory if mysql and environment is used)
   MYSQL_PORT                  The port of the mysql/mariadb database
   MYSQL_SOCKET                The socket of the mysql/mariadb database
   MYSQL_USERNAME|MYSQL_USER   The username of the mysql/mariadb database login (MYSQL_USERNAME is for mysql, MYSQL_USER for mariadb)
   MYSQL_PASSWORD              The password of the mysql/mariadb database login
   MYSQL_DATABASE              The name of the mysql/mariadb database
   FRIENDICA_URL               The full base URL of Friendica - f.e. 'https://friendica.local/sub'
   FRIENDICA_PHP_PATH          The path of the PHP binary - leave empty for auto detection
   FRIENDICA_BASE_PATH         The basepath of Friendica - leave empty for auto detection
   FRIENDICA_ADMIN_MAIL        The admin email address of Friendica (this email will be used for admin access)
   FRIENDICA_TZ                The timezone of Friendica
   FRIENDICA_LANG              The langauge of Friendica

Examples
	bin/console autoinstall -f 'input.config.php
		Installs Friendica with the prepared 'input.config.php' file

	bin/console autoinstall --savedb
		Installs Friendica with environment variables and saves them to the 'config/local.config.php' file

	bin/console autoinstall -H localhost -p 3365 -u user -P password1234 -d friendica -U https://friendica.fqdn
		Installs Friendica with a local mysql database with credentials
HELP;

		$console = $this->createConsole();
		$console->setOption('h', true);
		self::assertEquals($theHelp . "\n", $this->dumpExecute($console));
	}

	private function assertFinished($txt, $withconfig = false, $copyfile = false)
	{
		$cfg = '';

		if ($withconfig) {
			$cfg = <<<CFG

Creating config file...
 Complete!
CFG;
		}

		if ($copyfile) {
			$cfg = <<<CFG

Copying config file...
 Complete!
CFG;
		}

		$finished = <<<FIN
Initializing setup...
 Complete!

Checking environment...
 NOTICE: Not checking .htaccess/URL-Rewrite during CLI installation.

 Complete!
{$cfg}

Checking database...
 Complete!

Inserting data into database...

 Complete!

Installing theme
 Complete


Installation is finished

FIN;
		self::assertEquals($finished, $txt);
	}

	private function assertFinishedWithConfigFile($txt, string $configFile)
	{
		$finished = <<<FIN
Initializing setup...
 Complete!

Checking environment...
 NOTICE: Not checking .htaccess/URL-Rewrite during CLI installation.

 Complete!

Loading config file '$configFile'...
 Complete!

Checking database...
 Complete!

Inserting data into database...

Copying config file...
 Complete!

Installing theme
 Complete


Installation is finished

FIN;
		self::assertEquals($finished, $txt);
	}

	private function assertStuckDB($txt)
	{
		$dbErrorLine = 'Could not connect to database.: ';
		$finished    = <<<FIN
Initializing setup...
 Complete!

Checking environment...
 NOTICE: Not checking .htaccess/URL-Rewrite during CLI installation.

 Complete!

Creating config file...
 Complete!

Checking database...
[Error] --------
{$dbErrorLine}


FIN;

		self::assertEquals($finished, $txt);
	}

	private function assertStuckURL($txt)
	{
		$finished = <<<FIN
Initializing setup...
 Complete!

Checking environment...
 NOTICE: Not checking .htaccess/URL-Rewrite during CLI installation.

 Complete!

Creating config file...
The Friendica URL has to be set during CLI installation.

FIN;

		self::assertEquals($finished, $txt);
	}

	/**
	 * Asserts one config entry
	 *
	 * @param string     $cat           The category to test
	 * @param string     $key           The key to test
	 * @param null|array $assertion     The asserted value (null = empty, or array/string)
	 * @param string     $default_value The default value
	 */
	public function assertConfigEntry($cat, $key, $assertion = null, $default_value = null)
	{
		if (!empty($assertion[$cat][$key])) {
			self::assertEquals($assertion[$cat][$key], $this->configCache->get($cat, $key));
		} elseif (!empty($assertion) && !is_array($assertion)) {
			self::assertEquals($assertion, $this->configCache->get($cat, $key));
		} elseif (!empty($default_value)) {
			self::assertEquals($default_value, $this->configCache->get($cat, $key));
		} else {
			self::assertEmpty($this->configCache->get($cat, $key), $this->configCache->get($cat, $key));
		}
	}

	private function createConsole(?array $argv = null): AutomaticInstallation
	{
		return new AutomaticInstallation(
			$this->configCache,
			$this->configMock,
			$this->dba,
			$this->installerMock,
			$argv ?? $this->consoleArgv,
		);
	}


	/**
	 * Asserts all config entries
	 *
	 * @param null|array $assertion    The optional assertion array
	 * @param boolean    $saveDb       True, if the db credentials should get saved to the file
	 * @param boolean    $default      True, if we use the default values
	 * @param boolean    $defaultDb    True, if we use the default value for the DB
	 * @param boolean    $realBasepath True, if we use the real basepath of the installation, not the mocked one
	 */
	public function assertConfig($assertion = null, $saveDb = false, $default = true, $defaultDb = true, $realBasepath = false)
	{
		if (!empty($assertion['database']['hostname'])) {
			$assertion['database']['hostname'] .= (!empty($assertion['database']['port']) ? ':' . $assertion['database']['port'] : '');
		}

		self::assertConfigEntry('database', 'hostname', ($saveDb) ? $assertion : null, (!$saveDb || $defaultDb) ? Installer::DEFAULT_HOST : null);
		self::assertConfigEntry('database', 'username', ($saveDb) ? $assertion : null);
		self::assertConfigEntry('database', 'password', ($saveDb) ? $assertion : null);
		self::assertConfigEntry('database', 'database', ($saveDb) ? $assertion : null);

		self::assertConfigEntry('config', 'admin_email', $assertion);
		self::assertConfigEntry('config', 'php_path', trim(shell_exec('which php')));
		// config.hostname is only set when loading a config file (-f option), not by other paths

		self::assertConfigEntry('system', 'default_timezone', $assertion, ($default) ? Installer::DEFAULT_TZ : null);
		self::assertConfigEntry('system', 'language', $assertion, ($default) ? Installer::DEFAULT_LANG : null);
		self::assertConfigEntry('system', 'url', $assertion);
		// ssl_policy is only set when loading a config file (-f option), not by other paths
		self::assertConfigEntry('system', 'basepath', ($realBasepath) ? $this->root->url() : $assertion);
	}
}
