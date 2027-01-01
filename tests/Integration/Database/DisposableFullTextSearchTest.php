<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Database;

use Friendica\Database\DBA;
use Friendica\Database\DisposableFullTextSearch;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\Database\StaticDatabaseWithFullTextSearch;

final class DisposableFullTextSearchTest extends FixtureTestCase
{
	protected string $databaseClass = StaticDatabaseWithFullTextSearch::class;

	public function testOnlyTheOwnTextIsSearched(): void
	{
		$cats = new DisposableFullTextSearch(DI::dba(), 'A text about cats');
		$dogs = new DisposableFullTextSearch(DI::dba(), 'A text about dogs');

		self::assertTrue($cats->match('cats'));
		self::assertFalse($cats->match('dogs'));
		self::assertTrue($dogs->match('dogs'));
	}

	public function testTextIsRemovedAfterwards(): void
	{
		$search = new DisposableFullTextSearch(DI::dba(), 'A text about cats');
		self::assertTrue(DBA::exists('check-full-text-search', ['searchtext' => 'A text about cats']));

		unset($search);
		self::assertFalse(DBA::exists('check-full-text-search', ['searchtext' => 'A text about cats']));
	}
}
