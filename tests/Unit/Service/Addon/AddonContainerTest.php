<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Service\Addon;

use Friendica\Core\Container;
use Friendica\Service\Addon\AddonContainer;
use PHPUnit\Framework\TestCase;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class AddonContainerTest extends TestCase
{
	public function testARequestedServiceOfTheCoreIsProvided(): void
	{
		$logger = new NullLogger();
		$core   = $this->createStub(Container::class);
		$core->method('has')->willReturn(true);
		$core->method('create')->willReturn($logger);

		$container = new AddonContainer($core, [LoggerInterface::class => LoggerInterface::class]);

		$this->assertTrue($container->has(LoggerInterface::class));
		$this->assertSame($logger, $container->get(LoggerInterface::class));
	}

	public function testAServiceThatWasNotRequestedIsNotFound(): void
	{
		$core = $this->createStub(Container::class);
		$core->method('has')->willReturn(true);

		$container = new AddonContainer($core, []);

		$this->assertFalse($container->has(LoggerInterface::class));
		$this->expectException(NotFoundExceptionInterface::class);

		$container->get(LoggerInterface::class);
	}

	public function testAServiceTheCoreCannotProvideIsNotFound(): void
	{
		$core = $this->createMock(Container::class);
		$core->method('has')->willReturn(false);
		$core->expects($this->never())->method('create');

		$container = new AddonContainer($core, [LoggerInterface::class => LoggerInterface::class]);

		$this->assertFalse($container->has(LoggerInterface::class));
		$this->expectException(NotFoundExceptionInterface::class);

		$container->get(LoggerInterface::class);
	}
}
