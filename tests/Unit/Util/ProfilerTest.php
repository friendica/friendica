<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Util;

use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;

class ProfilerTest extends TestCase
{
	/**
	 * Test the Profiler setup
	 */
	public function testSetUp(): void
	{
		$config = $this->createMock(IManageConfigValues::class);
		$config->expects(self::exactly(2))->method('get')->willReturn(true);
		$profiler = new Profiler($config);

		self::assertInstanceOf(Profiler::class, $profiler); // @phpstan-ignore staticMethod.alreadyNarrowedType
	}

	/**
	 * A dataset for different profiling settings
	 * @return array
	 */
	public static function dataPerformance()
	{
		return [
			'database' => [
				'timestamp' => time(),
				'name'      => 'database',
				'functions' => ['test', 'it'],
			],
			'database_write' => [
				'timestamp' => time(),
				'name'      => 'database_write',
				'functions' => ['test', 'it2'],
			],
			'cache' => [
				'timestamp' => time(),
				'name'      => 'cache',
				'functions' => ['test', 'it3'],
			],
			'cache_write' => [
				'timestamp' => time(),
				'name'      => 'cache_write',
				'functions' => ['test', 'it4'],
			],
			'network' => [
				'timestamp' => time(),
				'name'      => 'network',
				'functions' => ['test', 'it5'],
			],
			'file' => [
				'timestamp' => time(),
				'name'      => 'file',
				'functions' => [],
			],
			'rendering' => [
				'timestamp' => time(),
				'name'      => 'rendering',
				'functions' => ['test', 'it7'],
			],
			'session' => [
				'timestamp' => time(),
				'name'      => 'session',
				'functions' => ['test', 'it8'],
			],
			'marktime' => [
				'timestamp' => time(),
				'name'      => 'session',
				'functions' => ['test'],
			],
			// This one isn't set during reset
			'unknown' => [
				'timestamp' => time(),
				'name'      => 'unknown',
				'functions' => ['test'],
			],
		];
	}

	/**
	 * Test the Profiler savetimestamp
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataPerformance')]
	public function testSaveTimestamp($timestamp, $name, array $functions): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn(true);

		$profiler = new Profiler($config);

		foreach ($functions as $function) {
			$profiler->saveTimestamp($timestamp, $name, $function);
		}

		self::assertGreaterThanOrEqual(0, $profiler->get($name));
	}

	/**
	 * Test the Profiler reset
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataPerformance')]
	public function testReset($timestamp, $name, array $functions): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn(true);

		$profiler = new Profiler($config);

		$profiler->saveTimestamp($timestamp, $name);
		$profiler->reset();

		self::assertEquals(0, $profiler->get($name));
	}

	public static function dataBig()
	{
		return [
			'big' => [
				'data' => [
					'database' => [
						'timestamp' => time(),
						'name'      => 'database',
						'functions' => ['test', 'it'],
					],
					'database_write' => [
						'timestamp' => time(),
						'name'      => 'database_write',
						'functions' => ['test', 'it2'],
					],
					'cache' => [
						'timestamp' => time(),
						'name'      => 'cache',
						'functions' => ['test', 'it3'],
					],
					'cache_write' => [
						'timestamp' => time(),
						'name'      => 'cache_write',
						'functions' => ['test', 'it4'],
					],
					'network' => [
						'timestamp' => time(),
						'name'      => 'network',
						'functions' => ['test', 'it5'],
					],
				],
			],
		];
	}

	/**
	 * Test the output of the Profiler
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataBig')]
	public function testSaveLog($data): void
	{
		$messages = [];
		$logger   = $this->createMock(LoggerInterface::class);
		$logger->expects(self::exactly(2))->method('info')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
			},
		);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn(true);

		$profiler = new Profiler($config);

		foreach ($data as $perf => $items) {
			foreach ($items['functions'] as $function) {
				$profiler->saveTimestamp($items['timestamp'], $items['name'], $function);
			}
		}

		$profiler->saveLog($logger, 'test');

		self::assertContains('test', $messages);

		$output = $profiler->getRendertimeString();

		foreach ($data as $perf => $items) {
			foreach ($items['functions'] as $function) {
				// assert that the output contains the functions
				self::assertMatchesRegularExpression('/' . $function . ': \d+/', $output);
			}
		}
	}
}
