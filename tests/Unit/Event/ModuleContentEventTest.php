<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Base\Event\ModuleContentEvent;
use Friendica\Base\Event\NamedEvent;
use Friendica\Delivery\Module\Smilies;
use PHPUnit\Framework\TestCase;

class ModuleContentEventTest extends TestCase
{
	public function testImplementationOfInstances(): void
	{
		$event = new ModuleContentEvent('moduleName', Smilies::class, 'content');

		$this->assertInstanceOf(NamedEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public static function getPublicConstants(): array
	{
		return [
			[ModuleContentEvent::NAME, 'friendica.module_content'],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('getPublicConstants')]
	public function testPublicConstantsAreAvailable($value, $expected): void
	{
		$this->assertSame($expected, $value);
	}

	public function testGetNameReturnsName(): void
	{
		$event = new ModuleContentEvent('moduleName', Smilies::class, 'content');

		$this->assertSame('friendica.module_content', $event->getName());
	}

	public function testGetModuleNameReturnsModuleName(): void
	{
		$event = new ModuleContentEvent('moduleName', Smilies::class, 'content');

		$this->assertSame('moduleName', $event->getModuleName());
	}

	public function testGetModuleClassReturnsModuleClass(): void
	{
		$event = new ModuleContentEvent('moduleName', Smilies::class, 'content');

		$this->assertSame(Smilies::class, $event->getModuleClass());
	}

	public function testGetContentReturnsCorrectString(): void
	{
		$event = new ModuleContentEvent('moduleName', Smilies::class, 'myContent');

		$this->assertSame('myContent', $event->getContent());
	}

	public function testSetContentUpdatesContent(): void
	{
		$event = new ModuleContentEvent('moduleName', Smilies::class, 'oldContent');

		$event->setContent('newContent');

		$this->assertSame('newContent', $event->getContent());
	}
}
