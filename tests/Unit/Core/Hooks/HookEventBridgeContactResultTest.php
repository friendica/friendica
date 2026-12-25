<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Hooks;

use Friendica\Base\Hooks\HookEventBridge;
use Friendica\Base\Event\AvatarLookupEvent;
use Friendica\Base\Event\BlockContactEvent;
use Friendica\Base\Event\RevokeFollowContactEvent;
use Friendica\Base\Event\UnblockContactEvent;
use Friendica\Base\Event\UnfollowContactEvent;
use PHPUnit\Framework\TestCase;

/**
 * Tests the handling of the hook results of the contact events
 */
class HookEventBridgeContactResultTest extends TestCase
{
	protected function tearDown(): void
	{
		// Reset the mocked Hook call to prevent it from leaking into other tests
		$reflectionProperty = new \ReflectionProperty(HookEventBridge::class, 'mockedCallHook');
		$reflectionProperty->setValue(null, null);

		parent::tearDown();
	}

	/**
	 * @return array<string, array{array<string, mixed>, string, bool}>
	 */
	public static function getAvatarLookupHookResultData(): array
	{
		return [
			'url and success'       => [['url' => 'https://avatar.example/a.png', 'success' => true], 'https://avatar.example/a.png', true],
			'missing keys'          => [[], 'https://original.example', false],
			'url of the wrong type' => [['url' => ['a'], 'success' => true], 'https://original.example', true],
			'url is false'          => [['url' => false, 'success' => 1], 'https://original.example', true],
			'success is false'      => [['url' => 'https://avatar.example/a.png', 'success' => false], 'https://avatar.example/a.png', false],
		];
	}

	/**
	 * @param array<string, mixed> $result
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('getAvatarLookupHookResultData')]
	public function testOnAvatarLookupEventHandlesHookResults(array $result, string $expectedUrl, bool $expectedSuccess): void
	{
		$event = new AvatarLookupEvent(48, 'mail@example.com', 'https://original.example', false);

		$reflectionProperty = new \ReflectionProperty(HookEventBridge::class, 'mockedCallHook');

		$reflectionProperty->setValue(null, static fn (string $name, array $data): array => $result);

		HookEventBridge::onAvatarLookupEvent($event);

		$this->assertSame($expectedUrl, $event->getUrl());
		$this->assertSame($expectedSuccess, $event->isSuccess());
	}

	/**
	 * @return array<string, array{class-string, string, array<string, mixed>, ?bool}>
	 */
	public static function getContactResultHookData(): array
	{
		$cases = [];

		foreach ([
			'block'         => [BlockContactEvent::class, 'onBlockContactEvent'],
			'unblock'       => [UnblockContactEvent::class, 'onUnblockContactEvent'],
			'unfollow'      => [UnfollowContactEvent::class, 'onUnfollowContactEvent'],
			'revoke follow' => [RevokeFollowContactEvent::class, 'onRevokeFollowContactEvent'],
		] as $name => [$class, $method]) {
			$cases[$name . ': true']    = [$class, $method, ['result' => true], true];
			$cases[$name . ': 1']       = [$class, $method, ['result' => 1], true];
			$cases[$name . ': string']  = [$class, $method, ['result' => 'yes'], true];
			$cases[$name . ': false']   = [$class, $method, ['result' => false], false];
			$cases[$name . ': null']    = [$class, $method, ['result' => null], null];
			$cases[$name . ': missing'] = [$class, $method, [], null];
		}

		return $cases;
	}

	/**
	 * The legacy functions return the result of the hook as ?bool, so truthy values count as true, a missing result stays null.
	 *
	 * @param array<string, mixed> $hookResult
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('getContactResultHookData')]
	public function testContactEventsHandleTheResultOfTheHook(string $class, string $method, array $hookResult, ?bool $expected): void
	{
		$event = new $class(['id' => 1], 42);

		$reflectionProperty = new \ReflectionProperty(HookEventBridge::class, 'mockedCallHook');

		$reflectionProperty->setValue(null, static fn (string $name, array $data): array => $hookResult);

		HookEventBridge::$method($event);

		$this->assertSame($expected, $event->getResult());
	}
}
