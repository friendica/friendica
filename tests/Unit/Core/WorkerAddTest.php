<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core;

use Dice\Dice;
use Friendica\Base\Event\EventDispatcher;
use Friendica\Base\Queue\Worker;
use Friendica\DI;
use Friendica\Base\Event\AddWorkerTaskEvent;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

class WorkerAddTest extends TestCase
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

	public function testAddWithoutArgumentsAddsNoTask(): void
	{
		$dispatched = false;

		$this->eventDispatcher->addListener(AddWorkerTaskEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		$this->assertSame(0, Worker::add());
		$this->assertFalse($dispatched);
	}

	public function testAddDispatchesTheTaskArguments(): void
	{
		$args = null;

		$this->eventDispatcher->addListener(AddWorkerTaskEvent::NAME, function (AddWorkerTaskEvent $event) use (&$args): void {
			$args = $event->getArgsArray();

			$event->setRunCmd(false);
		});

		Worker::add(Worker::PRIORITY_LOW, 'Notifier', 'delete', 42);

		$this->assertSame([Worker::PRIORITY_LOW, 'Notifier', 'delete', 42], $args);
	}

	public function testAnAddonCanPreventTheTask(): void
	{
		$this->eventDispatcher->addListener(AddWorkerTaskEvent::NAME, function (AddWorkerTaskEvent $event): void {
			$this->assertTrue($event->isRunCmd());

			$event->setRunCmd(false);
		});

		$this->assertSame(1, Worker::add(Worker::PRIORITY_MEDIUM, 'Notifier', 'delete', 42));
	}
}
