<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol;

use Friendica\Protocol\Email;
use PHPUnit\Framework\TestCase;

class EmailTest extends TestCase
{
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
}
