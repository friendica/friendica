<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol;

use Dice\Dice;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\DI;
use Friendica\Delivery\Protocol\Email;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class EmailTest extends TestCase
{
	use MockeryPHPUnitIntegration;

	private function useConfig(string $allowedInternalHosts = ''): void
	{
		$config = \Mockery::mock(IManageConfigValues::class);
		$config->shouldReceive('get')->with('system', 'block_private_addresses', true)->andReturn(true);
		$config->shouldReceive('get')->with('system', 'allowed_internal_hosts', '')->andReturn($allowedInternalHosts);

		$baseUrl = \Mockery::mock(BaseURL::class);
		$baseUrl->shouldReceive('getHost')->andReturn('friendica.local');

		$dice = \Mockery::mock(Dice::class);
		$dice->shouldReceive('create')->with(IManageConfigValues::class)->andReturn($config);
		$dice->shouldReceive('create')->with(BaseURL::class)->andReturn($baseUrl);
		$dice->shouldReceive('create')->with(LoggerInterface::class)->andReturn(new NullLogger());

		DI::init($dice, true);
	}

	public static function dataMailboxHost(): array
	{
		return [
			'host-only' => [
				'mailbox'  => '{imap.example.com}INBOX',
				'expected' => 'imap.example.com',
			],
			'host-port-flags' => [
				'mailbox'  => '{127.0.0.1:1143/ssl/novalidate-cert}INBOX',
				'expected' => '127.0.0.1',
			],
			'flags-in-server' => [
				'mailbox'  => '{10.0.0.1/notls:993}INBOX',
				'expected' => '10.0.0.1',
			],
			'ipv6' => [
				'mailbox'  => '{[::1]:993/ssl}INBOX',
				'expected' => '[::1]',
			],
			'no-braces' => [
				'mailbox'  => 'INBOX',
				'expected' => '',
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataMailboxHost')]
	public function testGetMailboxHost(string $mailbox, string $expected): void
	{
		self::assertSame($expected, Email::getMailboxHost($mailbox));
	}

	public function testConstructedMailboxNameKeepsServer(): void
	{
		$mailbox = Email::constructMailboxName(['server' => '192.168.1.1', 'port' => 993, 'ssltype' => 'ssl', 'mailbox' => 'INBOX']);

		self::assertSame('192.168.1.1', Email::getMailboxHost($mailbox));
	}

	public static function dataMailServer(): array
	{
		return [
			'public-ip' => [
				'mailbox'  => '{93.184.215.14:993/ssl}INBOX',
				'expected' => true,
			],
			'private-ip' => [
				'mailbox'  => '{192.168.1.1:993/ssl}INBOX',
				'expected' => false,
			],
			'loopback-ipv6' => [
				'mailbox'  => '{[::1]:993/ssl}INBOX',
				'expected' => false,
			],
			'unresolvable-host' => [
				'mailbox'  => '{imap..invalid:993/ssl}INBOX',
				'expected' => false,
			],
			'no-host' => [
				'mailbox'  => 'INBOX',
				'expected' => false,
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataMailServer')]
	public function testIsAllowedMailServer(string $mailbox, bool $expected): void
	{
		$this->useConfig();

		self::assertSame($expected, Email::isAllowedMailServer($mailbox));
	}

	public function testAllowedInternalMailServer(): void
	{
		$this->useConfig('127.0.0.1');

		self::assertTrue(Email::isAllowedMailServer('{127.0.0.1:1143/notls}INBOX'));
	}
}
