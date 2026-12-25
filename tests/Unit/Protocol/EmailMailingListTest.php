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

class EmailMailingListTest extends TestCase
{
	public static function dataHeader(): array
	{
		return [
			'mailing list' => [
				"From: alice@mail.example\r\nList-Id: Test <list.lists.example>\r\nList-Post: <mailto:List@lists.example>\r\n",
				'list@lists.example',
			],
			'folded header with several addresses' => [
				"List-ID: <list.lists.example>\r\nList-Post: <https://lists.example/list/post>,\r\n\t<mailto:list@lists.example?subject=Test>\r\n",
				'list@lists.example',
			],
			'list without posting' => [
				"List-Id: <news.lists.example>\r\nList-Post: NO\r\nList-Unsubscribe: <mailto:leave@lists.example>\r\n",
				'',
			],
			'no list id' => [
				"From: alice@mail.example\r\nList-Post: <mailto:list@lists.example>\r\n",
				'',
			],
			'personal mail' => [
				"From: alice@mail.example\r\nSubject: List-Id: <mailto:list@lists.example>\r\n",
				'',
			],
		];
	}

	#[DataProvider('dataHeader')]
	public function testGetMailingListAddress(string $header, string $expected): void
	{
		self::assertSame($expected, Email::getMailingListAddress($header));
	}
}
