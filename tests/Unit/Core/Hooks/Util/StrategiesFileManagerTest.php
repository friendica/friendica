<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Core\Hooks\Util;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Hooks\Capability\ICanRegisterStrategies;
use Friendica\Core\Hooks\Exceptions\HookConfigException;
use Friendica\Core\Hooks\Util\StrategiesFileManager;
use Friendica\Test\Util\VFSTrait;
use org\bovigo\vfs\vfsStream;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;

class StrategiesFileManagerTest extends TestCase
{
	use VFSTrait;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setUpVfsDir();
	}

	public static function dataHooks(): array
	{
		return [
			'normal' => [
				'content' => <<<EOF
					<?php

					return [
						\Psr\Log\LoggerInterface::class => [
							\Psr\Log\NullLogger::class => [''],
						],
					];
					EOF,
				'addonContent' => <<<EOF
					<?php

					return [];
					EOF,
				'assertStrategies' => [
					[LoggerInterface::class, NullLogger::class, ''],
				],
			],
			'normalWithString' => [
				'content' => <<<EOF
					<?php

					return [
						\Psr\Log\LoggerInterface::class => [
							\Psr\Log\NullLogger::class => '',
						],
					];
					EOF,
				'addonContent' => <<<EOF
					<?php

					return [];
					EOF,
				'assertStrategies' => [
					[LoggerInterface::class, NullLogger::class, ''],
				],
			],
			'withAddons' => [
				'content' => <<<EOF
					<?php

					return [
						\Psr\Log\LoggerInterface::class => [
							\Psr\Log\NullLogger::class => [''],
						],
					];
					EOF,
				'addonContent' => <<<EOF
					<?php

					return [
						\Psr\Log\LoggerInterface::class => [
							\Psr\Log\NullLogger::class => ['null'],
						],
					];
					EOF,
				'assertStrategies' => [
					[LoggerInterface::class, NullLogger::class, ''],
					[LoggerInterface::class, NullLogger::class, 'null'],
				],
			],
			'withAddonsWithString' => [
				'content' => <<<EOF
					<?php

					return [
							\Psr\Log\LoggerInterface::class => [
								\Psr\Log\NullLogger::class => [''],
							],
					];
					EOF,
				'addonContent' => <<<EOF
					<?php

					return [
							\Psr\Log\LoggerInterface::class => [
								\Psr\Log\NullLogger::class => ['null'],
							],
					];
					EOF,
				'assertStrategies' => [
					[LoggerInterface::class, NullLogger::class, ''],
					[LoggerInterface::class, NullLogger::class, 'null'],
				],
			],
			// This should work because unique name convention is part of the instance manager logic, not of the file-infrastructure layer
			'withAddonsDoubleNamed' => [
				'content' => <<<EOF
					<?php

					return [
						\Psr\Log\LoggerInterface::class => [
							\Psr\Log\NullLogger::class => [''],
						],
					];
					EOF,
				'addonContent' => <<<EOF
					<?php

					return [
						\Psr\Log\LoggerInterface::class => [
							\Psr\Log\NullLogger::class => [''],
						],
					];
					EOF,
				'assertStrategies' => [
					[LoggerInterface::class, NullLogger::class, ''],
					[LoggerInterface::class, NullLogger::class, ''],
				],
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataHooks')]
	public function testSetupHooks(string $content, string $addonContent, array $assertStrategies): void
	{
		vfsStream::newFile(StrategiesFileManager::STATIC_DIR . '/' . StrategiesFileManager::CONFIG_NAME . '.config.php')
			->withContent($content)
			->at($this->root);

		vfsStream::newFile('addon/testaddon/' . StrategiesFileManager::STATIC_DIR . '/' . StrategiesFileManager::CONFIG_NAME . '.config.php')
			->withContent($addonContent)
			->at($this->root);

		$config = $this->createMock(IManageConfigValues::class);
		$config->expects(self::once())->method('get')->willReturn(['testaddon' => ['admin' => false]]);

		$hookFileManager = new StrategiesFileManager($this->root->url(), $config);

		$registered      = [];
		$instanceManager = $this->createStub(ICanRegisterStrategies::class);
		$instanceManager->method('registerStrategy')->willReturnCallback(
			function (string ...$strategy) use (&$registered, $instanceManager): ICanRegisterStrategies {
				$registered[] = $strategy;

				return $instanceManager;
			},
		);

		$hookFileManager->loadConfig();
		$hookFileManager->setupStrategies($instanceManager);

		self::assertEqualsCanonicalizing($assertStrategies, $registered);
	}

	/**
	 * Test the exception in case the strategies.config.php file is missing
	 */
	public function testMissingStrategiesFile(): void
	{
		$config          = $this->createStub(IManageConfigValues::class);
		$hookFileManager = new StrategiesFileManager($this->root->url(), $config);

		self::expectException(HookConfigException::class);
		self::expectExceptionMessage(sprintf(
			'config file %s does not exist.',
			$this->root->url() . '/' . StrategiesFileManager::STATIC_DIR . '/' . StrategiesFileManager::CONFIG_NAME . '.config.php',
		));

		$hookFileManager->loadConfig();
	}

	/**
	 * Test the exception in case the strategies.config.php file is wrong
	 */
	public function testWrongStrategiesFile(): void
	{
		$config          = $this->createStub(IManageConfigValues::class);
		$hookFileManager = new StrategiesFileManager($this->root->url(), $config);

		vfsStream::newFile(StrategiesFileManager::STATIC_DIR . '/' . StrategiesFileManager::CONFIG_NAME . '.config.php')
				 ->withContent("<?php return 'WRONG_CONTENT';")
				 ->at($this->root);

		self::expectException(HookConfigException::class);
		self::expectExceptionMessage(sprintf(
			'Error loading config file %s.',
			$this->root->url() . '/' . StrategiesFileManager::STATIC_DIR . '/' . StrategiesFileManager::CONFIG_NAME . '.config.php',
		));

		$hookFileManager->loadConfig();
	}
}
