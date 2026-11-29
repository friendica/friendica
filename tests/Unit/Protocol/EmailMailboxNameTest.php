<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol;

use Friendica\Protocol\Email;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmailMailboxNameTest extends TestCase
{
	public static function dataMailboxName(): array
	{
		return [
			'tls validates' => [
				['server' => 'imap.example.org', 'port' => 993, 'ssltype' => 'tls', 'novalidate_cert' => 0, 'mailbox' => 'INBOX'],
				'{imap.example.org:993/tls}INBOX',
			],
			'ssl validates' => [
				['server' => 'imap.example.org', 'port' => 993, 'ssltype' => 'ssl', 'novalidate_cert' => 0, 'mailbox' => 'INBOX'],
				'{imap.example.org:993/ssl}INBOX',
			],
			'ssl without validation' => [
				['server' => 'imap.example.org', 'port' => 993, 'ssltype' => 'ssl', 'novalidate_cert' => 1, 'mailbox' => 'INBOX'],
				'{imap.example.org:993/ssl/novalidate-cert}INBOX',
			],
			'missing flag validates' => [
				['server' => 'imap.example.org', 'port' => 993, 'ssltype' => 'ssl', 'mailbox' => 'INBOX'],
				'{imap.example.org:993/ssl}INBOX',
			],
			'notls ignores flag' => [
				['server' => 'imap.example.org', 'port' => 143, 'ssltype' => 'notls', 'novalidate_cert' => 1, 'mailbox' => 'INBOX'],
				'{imap.example.org:143/notls}INBOX',
			],
			'no port' => [
				['server' => 'imap.example.org', 'port' => 0, 'ssltype' => 'tls', 'novalidate_cert' => 0, 'mailbox' => 'INBOX'],
				'{imap.example.org/tls}INBOX',
			],
			'empty ssltype keeps default' => [
				['server' => 'imap.example.org', 'port' => 143, 'ssltype' => '', 'novalidate_cert' => 0, 'mailbox' => 'INBOX'],
				'{imap.example.org:143}INBOX',
			],
			'uppercase ssltype' => [
				['server' => 'imap.example.org', 'port' => 993, 'ssltype' => 'SSL', 'novalidate_cert' => 0, 'mailbox' => 'INBOX'],
				'{imap.example.org:993/ssl}INBOX',
			],
			'injected flags fall back to tls' => [
				['server' => 'imap.example.org', 'port' => 993, 'ssltype' => 'ssl/novalidate-cert', 'novalidate_cert' => 0, 'mailbox' => 'INBOX'],
				'{imap.example.org:993/tls}INBOX',
			],
		];
	}

	#[DataProvider('dataMailboxName')]
	public function testConstructMailboxName(array $mailacct, string $expected): void
	{
		self::assertSame($expected, Email::constructMailboxName($mailacct));
	}

	public static function dataSslType(): array
	{
		return [
			'tls'                      => ['tls', false, 'tls'],
			'ssl'                      => ['ssl', false, 'ssl'],
			'uppercase'                => [' TLS ', false, 'tls'],
			'notls not allowed'        => ['notls', false, null],
			'notls allowed'            => ['notls', true, 'notls'],
			'empty'                    => ['', false, null],
			'injected flags'           => ['ssl/novalidate-cert', false, null],
			'injected flags, insecure' => ['notls/novalidate-cert', true, null],
			'unknown'                  => ['starttls', true, null],
		];
	}

	#[DataProvider('dataSslType')]
	public function testNormalizeSslType(string $ssltype, bool $allowInsecure, ?string $expected): void
	{
		self::assertSame($expected, Email::normalizeSslType($ssltype, $allowInsecure));
	}
}
