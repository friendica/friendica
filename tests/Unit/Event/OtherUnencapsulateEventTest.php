<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Base\Event\AbstractEvent;
use Friendica\Base\Event\OtherUnencapsulateEvent;
use PHPUnit\Framework\TestCase;

class OtherUnencapsulateEventTest extends TestCase
{
	private function createEvent(): OtherUnencapsulateEvent
	{
		return new OtherUnencapsulateEvent(['key' => 'value'], 'prvkey', 'aes256cbc');
	}

	public function testImplementationOfAbstractEvent(): void
	{
		$event = $this->createEvent();

		$this->assertInstanceOf(AbstractEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public function testGetNameReturnsName(): void
	{
		$event = $this->createEvent();

		$this->assertSame(OtherUnencapsulateEvent::NAME, $event->getName());
	}

	public function testGetDataArrayReturnsValue(): void
	{
		$event = $this->createEvent();

		$this->assertSame(['key' => 'value'], $event->getDataArray());
	}

	public function testGetPrivateKeyReturnsValue(): void
	{
		$event = $this->createEvent();

		$this->assertSame('prvkey', $event->getPrivateKey());
	}

	public function testGetAlgReturnsValue(): void
	{
		$event = $this->createEvent();

		$this->assertSame('aes256cbc', $event->getAlg());
	}

	public function testGetResultReturnsDataByDefault(): void
	{
		$event = $this->createEvent();

		$this->assertSame(['key' => 'value'], $event->getResult());
	}

	public function testSetResult(): void
	{
		$event = $this->createEvent();

		$event->setResult(['data' => 'decrypted']);

		$this->assertSame(['data' => 'decrypted'], $event->getResult());
	}
}
