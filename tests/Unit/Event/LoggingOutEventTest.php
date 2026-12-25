<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Base\Event\NamedEvent;
use Friendica\Base\Event\LoggingOutEvent;
use PHPUnit\Framework\TestCase;

class LoggingOutEventTest extends TestCase
{
	public function testImplementationOfNamedEvent(): void
	{
		$event = new LoggingOutEvent();

		$this->assertInstanceOf(NamedEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public function testGetNameReturnsName(): void
	{
		$event = new LoggingOutEvent();

		$this->assertSame(LoggingOutEvent::NAME, $event->getName());
	}
}
