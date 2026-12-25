<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Util;

use Dice\Dice;
use Friendica\Base\Event\EventDispatcher;
use Friendica\DI;
use Friendica\Base\Event\GenerateMapEvent;
use Friendica\Base\Event\GenerateNamedMapEvent;
use Friendica\Base\Event\MapGetCoordinatesEvent;
use Friendica\Base\Util\Map;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

class MapTest extends TestCase
{
	private EventDispatcher $eventDispatcher;

	protected function setUp(): void
	{
		parent::setUp();

		$this->eventDispatcher = new EventDispatcher();

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			EventDispatcherInterface::class => $this->eventDispatcher,
			default                         => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	public function testByCoordinatesSplitsTheCoordinatesAndUsesTheHtmlOfTheEvent(): void
	{
		$this->eventDispatcher->addListener(GenerateMapEvent::NAME, function (GenerateMapEvent $event): void {
			$this->assertSame('52.5200', $event->getLatitude());
			$this->assertSame('13.4050', $event->getLongitude());
			$this->assertSame(1, $event->getMode());

			$event->setHtml('<a href="map">Map</a>');
		});

		$this->assertSame('<a href="map">Map</a>', Map::byCoordinates('52.5200,13.4050', 1));
	}

	public function testByCoordinatesAcceptsSlashAndSpaceAsSeparator(): void
	{
		$splitted = [];

		$this->eventDispatcher->addListener(GenerateMapEvent::NAME, function (GenerateMapEvent $event) use (&$splitted): void {
			$splitted[] = [$event->getLatitude(), $event->getLongitude()];
		});

		Map::byCoordinates('1.5/2.5');
		Map::byCoordinates(' 3.5  4.5 ');

		$this->assertSame([['1.5', '2.5'], ['3.5', '4.5']], $splitted);
	}

	public function testByCoordinatesReturnsTheCoordinatesIfNoAddonProvidesHtml(): void
	{
		$this->assertSame('52.5200 13.4050', Map::byCoordinates('52.5200,13.4050'));
	}

	public function testByLocationUsesTheHtmlOfTheEvent(): void
	{
		$this->eventDispatcher->addListener(GenerateNamedMapEvent::NAME, function (GenerateNamedMapEvent $event): void {
			$this->assertSame('Berlin', $event->getLocation());

			$event->setHtml('<a href="map">Berlin</a>');
		});

		$this->assertSame('<a href="map">Berlin</a>', Map::byLocation('Berlin'));
	}

	public function testByLocationReturnsTheLocationIfNoAddonProvidesHtml(): void
	{
		$this->assertSame('Berlin', Map::byLocation('Berlin'));
	}

	public function testGetCoordinatesReturnsFalseIfNoAddonProvidesCoordinates(): void
	{
		$this->assertSame(['location' => 'Berlin', 'lat' => false, 'lon' => false], Map::getCoordinates('Berlin'));
	}

	public function testGetCoordinatesReturnsTheCoordinatesOfTheEvent(): void
	{
		$this->eventDispatcher->addListener(MapGetCoordinatesEvent::NAME, function (MapGetCoordinatesEvent $event): void {
			$event->setLatitude('52.5200');
			$event->setLongitude(13.405);
		});

		$this->assertSame(['location' => 'Berlin', 'lat' => '52.5200', 'lon' => 13.405], Map::getCoordinates('Berlin'));
	}
}
