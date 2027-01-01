<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Core\Event\AbstractEvent;
use Friendica\Event\BlockPlayerEvent;
use PHPUnit\Framework\TestCase;

class BlockPlayerEventTest extends TestCase
{
	private function createEvent(): BlockPlayerEvent
	{
		return new BlockPlayerEvent('https://example.com/video', 'https://example.com/player', '<iframe></iframe>', false);
	}

	public function testImplementationOfAbstractEvent(): void
	{
		$event = $this->createEvent();

		$this->assertInstanceOf(AbstractEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public function testGetNameReturnsName(): void
	{
		$event = $this->createEvent();

		$this->assertSame(BlockPlayerEvent::NAME, $event->getName());
	}

	public function testGettersReturnValues(): void
	{
		$event = $this->createEvent();

		$this->assertSame('https://example.com/video', $event->getUrl());
		$this->assertSame('https://example.com/player', $event->getPlayerUrl());
		$this->assertSame('<iframe></iframe>', $event->getEmbedHtml());
		$this->assertFalse($event->isBlocked());
	}

	public function testSetBlocked(): void
	{
		$event = $this->createEvent();

		$event->setBlocked(true);

		$this->assertTrue($event->isBlocked());
	}
}
