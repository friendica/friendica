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

class EmailMessageIdTest extends TestCase
{
	public static function dataMessageId(): array
	{
		return [
			'post' => [
				'https://friendica.example/objects/2b3a1c-4d5e',
				'https!objects/2b3a1c-4d5e@friendica.example',
			],
			'installation in a subdirectory' => [
				'http://friendica.example/sub.dir/objects/2b3a1c',
				'http!sub.dir/objects/2b3a1c@friendica.example',
			],
			'old urn' => [
				'urn:X-dfrn:friendica.example:1:2b3a1c',
				'urn!X-dfrn!1!2b3a1c@friendica.example',
			],
			'id of a received mail' => [
				'CAF1234=abc@mail.example',
				'CAF1234=abc@mail.example',
			],
			'port is not allowed in a message id' => [
				'https://friendica.example:8443/objects/2b3a1c',
				'https://friendica.example:8443/objects/2b3a1c',
			],
		];
	}

	#[DataProvider('dataMessageId')]
	public function testConversionIsReversible(string $uri, string $messageId): void
	{
		self::assertSame($messageId, Email::iri2msgid($uri));
		self::assertSame($uri, Email::msgid2iri($messageId));
	}

	public function testMessageIdInOldFormatIsKept(): void
	{
		self::assertSame('https://friendica.example/objects/2b3a1c', Email::msgid2iri('https://friendica.example/objects/2b3a1c'));
	}
}
