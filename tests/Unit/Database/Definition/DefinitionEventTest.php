<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Database\Definition;

use Dice\Dice;
use Friendica\Base\Event\EventDispatcher;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Base\Database\Definition\ViewDefinition;
use Friendica\DI;
use Friendica\Base\Event\DbStructureDefinitionEvent;
use Friendica\Base\Event\DbViewDefinitionEvent;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Tests that addons can extend the database definitions via events
 */
class DefinitionEventTest extends TestCase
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

	private function basePath(): string
	{
		return dirname(__DIR__, 4);
	}

	public function testDbaDefinitionLoadsTheAddonTables(): void
	{
		$this->eventDispatcher->addListener(DbStructureDefinitionEvent::NAME, function (DbStructureDefinitionEvent $event): void {
			$definition = $event->getDefinitionArray();

			$this->assertArrayHasKey('post-user', $definition);

			$definition['addon_table'] = ['comment' => 'Table of an addon', 'fields' => [], 'indexes' => []];

			$event->setDefinitionArray($definition);
		});

		$definition = (new DbaDefinition($this->basePath()))->load(true)->getAll();

		$this->assertArrayHasKey('addon_table', $definition);
		$this->assertArrayHasKey('post-user', $definition);
	}

	public function testDbaDefinitionDoesNotDispatchTheEventWithoutAddonStructure(): void
	{
		$dispatched = false;

		$this->eventDispatcher->addListener(DbStructureDefinitionEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		$definition = (new DbaDefinition($this->basePath()))->load()->getAll();

		$this->assertFalse($dispatched);
		$this->assertArrayNotHasKey('addon_table', $definition);
	}

	public function testViewDefinitionLoadsTheAddonViews(): void
	{
		$this->eventDispatcher->addListener(DbViewDefinitionEvent::NAME, function (DbViewDefinitionEvent $event): void {
			$definition = $event->getDefinitionArray();

			$this->assertNotEmpty($definition);

			$definition['addon-view'] = ['fields' => [], 'query' => 'FROM `item`'];

			$event->setDefinitionArray($definition);
		});

		$definition = (new ViewDefinition($this->basePath()))->load(true)->getAll();

		$this->assertArrayHasKey('addon-view', $definition);
	}

	public function testViewDefinitionDoesNotDispatchTheEventWithoutAddonStructure(): void
	{
		$dispatched = false;

		$this->eventDispatcher->addListener(DbViewDefinitionEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		$definition = (new ViewDefinition($this->basePath()))->load()->getAll();

		$this->assertFalse($dispatched);
		$this->assertArrayNotHasKey('addon-view', $definition);
	}
}
