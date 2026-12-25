<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Base\Event\ModuleInitEvent;
use Friendica\Base\Event\NamedEvent;
use Friendica\Delivery\Module\Smilies;
use PHPUnit\Framework\TestCase;

class ModuleInitEventTest extends TestCase
{
	public function testImplementationOfInstances(): void
	{
		$event = new ModuleInitEvent('moduleName', Smilies::class);

		$this->assertInstanceOf(NamedEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public static function getPublicConstants(): array
	{
		return [
			[ModuleInitEvent::NAME, 'friendica.module_init'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('getPublicConstants')]
	public function testPublicConstantsAreAvailable($value, $expected): void
	{
		$this->assertSame($expected, $value);
	}

	public function testGetNameReturnsName(): void
	{
		$event = new ModuleInitEvent('moduleName', Smilies::class);

		$this->assertSame('friendica.module_init', $event->getName());
	}

	public function testGetModuleNameReturnsModuleName(): void
	{
		$event = new ModuleInitEvent('moduleName', Smilies::class);

		$this->assertSame('moduleName', $event->getModuleName());
	}

	public function testGetModuleClassReturnsModuleClass(): void
	{
		$event = new ModuleInitEvent('moduleName', Smilies::class);

		$this->assertSame(Smilies::class, $event->getModuleClass());
	}
}
