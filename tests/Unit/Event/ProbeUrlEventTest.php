<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Core\Event\AbstractEvent;
use Friendica\Event\ProbeUrlEvent;
use PHPUnit\Framework\TestCase;

class ProbeUrlEventTest extends TestCase
{
	public function testImplementationOfAbstractEvent(): void
	{
		$event = new ProbeUrlEvent('https://example.com/channel');

		$this->assertInstanceOf(AbstractEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public function testGetNameReturnsName(): void
	{
		$event = new ProbeUrlEvent('https://example.com/channel');

		$this->assertSame(ProbeUrlEvent::NAME, $event->getName());
	}

	public function testGetUrlReturnsUrl(): void
	{
		$event = new ProbeUrlEvent('https://example.com/channel');

		$this->assertSame('https://example.com/channel', $event->getUrl());
	}

	public function testSetUrl(): void
	{
		$event = new ProbeUrlEvent('https://example.com/channel');

		$event->setUrl('https://example.com/channel/feed');

		$this->assertSame('https://example.com/channel/feed', $event->getUrl());
	}
}
