<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Util;

use Dice\Dice;
use Friendica\Base\Event\EventDispatcher;
use Friendica\DI;
use Friendica\Base\Event\OtherEncapsulateEvent;
use Friendica\Base\Event\OtherUnencapsulateEvent;
use Friendica\Base\Util\Crypto;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Tests the algorithms of Crypto that are provided by addons via events.
 */
class CryptoOtherAlgorithmTest extends TestCase
{
	private EventDispatcher $eventDispatcher;

	protected function setUp(): void
	{
		parent::setUp();

		$this->eventDispatcher = new EventDispatcher();

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			EventDispatcherInterface::class => $this->eventDispatcher,
			LoggerInterface::class          => new NullLogger(),
			default                         => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	public function testEncapsulateReturnsTheArrayOfTheAddon(): void
	{
		$encapsulated = ['encrypted' => true, 'data' => 'x', 'alg' => 'custom', 'key' => 'k', 'iv' => 'i'];

		$this->eventDispatcher->addListener(OtherEncapsulateEvent::NAME, function (OtherEncapsulateEvent $event) use ($encapsulated): void {
			$this->assertSame('data', $event->getData());
			$this->assertSame('pubkey', $event->getPubkey());
			$this->assertSame('custom', $event->getAlg());

			$event->setResult($encapsulated);
		});

		$this->assertSame($encapsulated, Crypto::encapsulate('data', 'pubkey', 'custom'));
	}

	public function testEncapsulateReturnsTheDataIfNoAddonHandlesTheAlgorithm(): void
	{
		$this->assertSame('data', Crypto::encapsulate('data', 'pubkey', 'custom'));
	}

	public function testUnencapsulateReturnsTheStringOfTheAddon(): void
	{
		$this->eventDispatcher->addListener(OtherUnencapsulateEvent::NAME, function (OtherUnencapsulateEvent $event): void {
			$this->assertSame('prvkey', $event->getPrivateKey());
			$this->assertSame('custom', $event->getAlg());

			$event->setResult('decrypted');
		});

		$this->assertSame('decrypted', Crypto::unencapsulate(['alg' => 'custom', 'data' => 'x'], 'prvkey'));
	}

	public function testUnencapsulateReturnsFalseIfTheAddonFailed(): void
	{
		$this->eventDispatcher->addListener(OtherUnencapsulateEvent::NAME, function (OtherUnencapsulateEvent $event): void {
			$event->setResult(false);
		});

		$this->assertFalse(Crypto::unencapsulate(['alg' => 'custom', 'data' => 'x'], 'prvkey'));
	}

	public function testUnencapsulateReturnsTheDataIfNoAddonHandlesTheAlgorithm(): void
	{
		$data = ['alg' => 'custom', 'data' => 'x'];

		$this->assertSame($data, Crypto::unencapsulate($data, 'prvkey'));
	}
}
