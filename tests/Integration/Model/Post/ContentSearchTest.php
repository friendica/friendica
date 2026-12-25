<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Post;

use Friendica\Database\DBA;
use Friendica\Model\Post\Content;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\Database\StaticDatabaseWithFullTextSearch;

final class ContentSearchTest extends FixtureTestCase
{
	private const UID       = 1042;
	private const OTHER_UID = 1043;

	// Posts of user 1042 in api.fixture.php
	private const RESTRICTED_URI_ID = 20003;
	private const PUBLIC_URI_ID     = 20006;

	protected string $databaseClass = StaticDatabaseWithFullTextSearch::class;

	protected function setUp(): void
	{
		parent::setUp();

		DBA::insert('post-searchindex', ['uri-id' => self::RESTRICTED_URI_ID, 'owner-id' => 3043, 'searchtext' => 'A hidden reply', 'restricted' => true]);
		DBA::insert('post-searchindex', ['uri-id' => self::PUBLIC_URI_ID, 'owner-id' => 3043, 'searchtext' => 'A public reply']);
	}

	public function testRestrictedPostsAreOnlyFoundByTheirReceivers(): void
	{
		self::assertSame([self::PUBLIC_URI_ID, self::RESTRICTED_URI_ID], Content::getURIIdListBySearch('reply', self::UID));
		self::assertSame([self::PUBLIC_URI_ID], Content::getURIIdListBySearch('reply', self::OTHER_UID));
		self::assertSame([self::PUBLIC_URI_ID], Content::getURIIdListBySearch('reply'));
	}

	public function testCountMatchesTheFoundPosts(): void
	{
		self::assertSame(2, Content::countBySearch('reply', self::UID));
		self::assertSame(1, Content::countBySearch('reply', self::OTHER_UID));
		self::assertSame(1, Content::countBySearch('reply'));
		self::assertSame(0, Content::countBySearch('unknown', self::UID));
	}

	public function testSearchIsLimitedToTheGivenRange(): void
	{
		self::assertSame([self::RESTRICTED_URI_ID], Content::getURIIdListBySearch('reply', self::UID, 0, 100, self::PUBLIC_URI_ID));
		self::assertSame([self::PUBLIC_URI_ID], Content::getURIIdListBySearch('reply', self::UID, 0, 100, 0, self::RESTRICTED_URI_ID));
	}
}
