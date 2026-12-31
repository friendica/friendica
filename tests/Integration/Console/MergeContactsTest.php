<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Console;

use Friendica\Console\MergeContacts;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\ItemURI;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\Intercept;

final class MergeContactsTest extends FixtureTestCase
{
	private function insertContact(string $url): int
	{
		DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => $url, 'uri-id' => ItemURI::getIdByURI($url)]);

		return DBA::lastInsertId();
	}

	public function testMergesOnlyContactsWithTheSameUri(): void
	{
		$single = $this->insertContact('http://merge.example/single');
		$first  = $this->insertContact('http://merge.example/double');
		$second = $this->insertContact('http://merge.example/double');

		Intercept::setUp();
		$console = new MergeContacts(DI::dba(), DI::l10n(), ['console.php', '--execute']);
		self::assertSame(0, $console->execute());

		self::assertTrue(DBA::exists('contact', ['id' => $single]));
		self::assertTrue(DBA::exists('contact', ['id' => $first]));
		self::assertFalse(DBA::exists('contact', ['id' => $second]));
	}
}
