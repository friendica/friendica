<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Worker;

use Dice\Dice;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\Event\EventDispatcher;
use Friendica\DI;
use Friendica\Base\Event\GlobalDirUpdateEvent;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Delivery\Worker\Directory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class DirectoryTest extends TestCase
{
	private EventDispatcher $eventDispatcher;

	private ICanSendHttpRequests&MockObject $httpClient;

	protected function setUp(): void
	{
		parent::setUp();

		$this->eventDispatcher = new EventDispatcher();
		$this->httpClient      = $this->createMock(ICanSendHttpRequests::class);

		$config = $this->createMock(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(
			fn (string $cat, string $key, $default = null): mixed => ($cat === 'system' && $key === 'directory') ? 'https://directory.example' : $default,
		);

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			EventDispatcherInterface::class => $this->eventDispatcher,
			IManageConfigValues::class      => $config,
			ICanSendHttpRequests::class     => $this->httpClient,
			LoggerInterface::class          => new NullLogger(),
			default                         => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	public function testTheProfileIsSubmittedToTheDirectory(): void
	{
		$this->httpClient->expects($this->once())
			->method('fetch')
			->with('https://directory.example/submit?url=' . bin2hex('https://friendica.example/profile/user'))
			->willReturn('');

		Directory::execute('https://friendica.example/profile/user');
	}

	public function testAnAddonCanChangeTheSubmittedUrl(): void
	{
		$this->eventDispatcher->addListener(GlobalDirUpdateEvent::NAME, function (GlobalDirUpdateEvent $event): void {
			$this->assertSame('https://friendica.example/profile/user', $event->getUrl());

			$event->setUrl('https://other.example/profile/user');
		});

		$this->httpClient->expects($this->once())
			->method('fetch')
			->with('https://directory.example/submit?url=' . bin2hex('https://other.example/profile/user'))
			->willReturn('');

		Directory::execute('https://friendica.example/profile/user');
	}

	public function testAnAddonCanStopTheSubmissionWithAnEmptyUrl(): void
	{
		$this->eventDispatcher->addListener(GlobalDirUpdateEvent::NAME, function (GlobalDirUpdateEvent $event): void {
			$event->setUrl('');
		});

		$this->httpClient->expects($this->never())->method('fetch');

		Directory::execute('https://friendica.example/profile/user');
	}
}
