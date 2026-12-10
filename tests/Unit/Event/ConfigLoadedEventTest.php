<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Base\Config\Util\ConfigFileManager;
use Friendica\Base\Event\ConfigLoadedEvent;
use Friendica\Base\Event\NamedEvent;
use PHPUnit\Framework\TestCase;

class ConfigLoadedEventTest extends TestCase
{
	public function testImplementationOfInstances(): void
	{
		$event = new ConfigLoadedEvent($this->createStub(ConfigFileManager::class));

		$this->assertInstanceOf(NamedEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public static function getPublicConstants(): array
	{
		return [
			[ConfigLoadedEvent::NAME, 'friendica.config_loaded'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('getPublicConstants')]
	public function testPublicConstantsAreAvailable($value, $expected): void
	{
		$this->assertSame($expected, $value);
	}

	public function testGetNameReturnsName(): void
	{
		$event = new ConfigLoadedEvent($this->createStub(ConfigFileManager::class));

		$this->assertSame('friendica.config_loaded', $event->getName());
	}

	public function testGetConfigReturnsCorrectString(): void
	{
		$config = $this->createStub(ConfigFileManager::class);

		$event = new ConfigLoadedEvent($config);

		$this->assertSame($config, $event->getConfig());
	}
}
