<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Hooks;

use Friendica\Base\Hooks\HookEventBridge;
use Friendica\Base\Event\AddWorkerTaskEvent;
use Friendica\Base\Event\FeatureEnabledEvent;
use Friendica\Base\Event\GlobalDirUpdateEvent;
use PHPUnit\Framework\TestCase;

/**
 * Tests the hooks where `null` has a meaning, like it had for the legacy hooks:
 * a hook can stop an action by setting its value to `null`.
 */
class HookEventBridgeNullResultTest extends TestCase
{
	protected function tearDown(): void
	{
		// Reset the mocked Hook call to prevent it from leaking into other tests
		$reflectionProperty = new \ReflectionProperty(HookEventBridge::class, 'mockedCallHook');
		$reflectionProperty->setValue(null, null);

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $hookResult
	 */
	private function mockHook(array $hookResult): void
	{
		$reflectionProperty = new \ReflectionProperty(HookEventBridge::class, 'mockedCallHook');
		$reflectionProperty->setValue(null, static fn (string $name, array $data): array => $hookResult);
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}>
	 */
	public static function getGlobalDirUpdateData(): array
	{
		return [
			'url is null stops the submission' => [['url' => null], ''],
			'url is changed'                   => [['url' => 'https://other.example'], 'https://other.example'],
			'url is missing'                   => [[], 'https://example.org/profile'],
			'url is of the wrong type'         => [['url' => ['a']], 'https://example.org/profile'],
		];
	}

	/**
	 * @param array<string, mixed> $hookResult
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('getGlobalDirUpdateData')]
	public function testGlobalDirUpdateEvent(array $hookResult, string $expected): void
	{
		$event = new GlobalDirUpdateEvent('https://example.org/profile');

		$this->mockHook($hookResult);

		HookEventBridge::onGlobalDirUpdateEvent($event);

		$this->assertSame($expected, $event->getUrl());
	}

	/**
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function getAddWorkerTaskData(): array
	{
		return [
			'run_cmd is null skips the task' => [['run_cmd' => null], false],
			'run_cmd is false'               => [['run_cmd' => false], false],
			'run_cmd is true'                => [['run_cmd' => true], true],
			'run_cmd is missing'             => [[], true],
		];
	}

	/**
	 * @param array<string, mixed> $hookResult
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('getAddWorkerTaskData')]
	public function testAddWorkerTaskEvent(array $hookResult, bool $expected): void
	{
		$event = new AddWorkerTaskEvent(['Notifier', 123], true);

		$this->mockHook($hookResult);

		HookEventBridge::onAddWorkerTaskEvent($event);

		$this->assertSame($expected, $event->isRunCmd());
	}

	/**
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function getFeatureEnabledData(): array
	{
		return [
			'enabled is null disables the feature' => [['enabled' => null], false],
			'enabled is false'                     => [['enabled' => false], false],
			'enabled is true'                      => [['enabled' => true], true],
			'enabled is missing'                   => [[], true],
		];
	}

	/**
	 * @param array<string, mixed> $hookResult
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('getFeatureEnabledData')]
	public function testFeatureEnabledEvent(array $hookResult, bool $expected): void
	{
		$event = new FeatureEnabledEvent(42, 'expanding_events', true);

		$this->mockHook($hookResult);

		HookEventBridge::onFeatureEnabledEvent($event);

		$this->assertSame($expected, $event->isEnabled());
	}
}
