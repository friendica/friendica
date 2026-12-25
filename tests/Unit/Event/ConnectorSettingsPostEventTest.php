<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Event;

use Friendica\Base\Event\AbstractEvent;
use Friendica\Base\Event\ConnectorSettingsPostEvent;
use PHPUnit\Framework\TestCase;

class ConnectorSettingsPostEventTest extends TestCase
{
	private function createEvent(): ConnectorSettingsPostEvent
	{
		return new ConnectorSettingsPostEvent([
			'diaspora-submit' => 'foo',
		]);
	}

	public function testImplementationOfAbstractEvent(): void
	{
		$event = $this->createEvent();

		$this->assertInstanceOf(AbstractEvent::class, $event); // @phpstan-ignore method.alreadyNarrowedType
	}

	public function testGetNameReturnsName(): void
	{
		$event = $this->createEvent();

		$this->assertSame(ConnectorSettingsPostEvent::NAME, $event->getName());
	}

	public function testGetRequestArrayReturnsValue(): void
	{
		$event = $this->createEvent();

		$this->assertSame([
			'diaspora-submit' => 'foo',
		], $event->getRequestArray());
	}
}
