<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Hooks;

use Friendica\Base\Hooks\HookEventBridge;
use Friendica\Base\Event\MapGetCoordinatesEvent;
use PHPUnit\Framework\TestCase;

/**
 * A geocoder addon can set the coordinates as numeric values, they are used by the ActivityPub location.
 */
class HookEventBridgeCoordinatesTest extends TestCase
{
	protected function tearDown(): void
	{
		// Reset the mocked Hook call to prevent it from leaking into other tests
		$reflectionProperty = new \ReflectionProperty(HookEventBridge::class, 'mockedCallHook');
		$reflectionProperty->setValue(null, null);

		parent::tearDown();
	}

	/**
	 * @return array<string, array{mixed, mixed, string|int|float|null, string|int|float|null}>
	 */
	public static function getCoordinatesData(): array
	{
		return [
			'strings'    => ['52.52', '13.405', '52.52', '13.405'],
			'floats'     => [52.52, 13.405, 52.52, 13.405],
			'ints'       => [52, 13, 52, 13],
			'false'      => [false, false, null, null],
			'null'       => [null, null, null, null],
			'wrong type' => [['a'], new \stdClass(), null, null],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('getCoordinatesData')]
	public function testOnMapGetCoordinatesEventTakesOverNumericCoordinates(mixed $lat, mixed $lon, string|int|float|null $expectedLat, string|int|float|null $expectedLon): void
	{
		$event = new MapGetCoordinatesEvent('Berlin');

		$reflectionProperty = new \ReflectionProperty(HookEventBridge::class, 'mockedCallHook');
		$reflectionProperty->setValue(null, static fn (string $name, array $data): array => ['location' => 'Berlin', 'lat' => $lat, 'lon' => $lon]);

		HookEventBridge::onMapGetCoordinatesEvent($event);

		$this->assertSame($expectedLat, $event->getLatitude());
		$this->assertSame($expectedLon, $event->getLongitude());
	}
}
