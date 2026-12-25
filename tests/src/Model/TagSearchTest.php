<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Model;

use Friendica\DI;
use Friendica\Domain\Post\Tag;
use Friendica\Test\FixtureTestCase;

class TagSearchTest extends FixtureTestCase
{
	private const UID = 1042;

	protected function setUp(): void
	{
		parent::setUp();

		// The threads 1, 3 and 6 of the fixture carry the tag
		DI::dba()->insert('tag', ['name' => 'friendicatest', 'url' => '', 'type' => 0]);
		$tagId = DI::dba()->lastInsertId();

		foreach ([20001, 20003, 20006] as $uriId) {
			DI::dba()->insert('post-tag', ['uri-id' => $uriId, 'type' => Tag::HASHTAG, 'tid' => $tagId, 'cid' => 0]);
		}
	}

	public function testAllPostsWithTheTagAreReturnedNewestFirst(): void
	{
		self::assertSame([20006, 20003, 20001], Tag::getURIIdListByTag('friendicatest', self::UID));
	}

	public function testOnlyPostsAfterTheFirstUriIdAreReturned(): void
	{
		self::assertSame([20006, 20003], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, 0, 20001));
		self::assertSame([20006], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, 0, 20003));
		self::assertSame([], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, 0, 20006));
	}

	public function testFirstAndLastUriIdCanBeCombined(): void
	{
		self::assertSame([20003], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, 20006, 20001));
	}

	public function testOtherTagsAreNotReturned(): void
	{
		self::assertSame([], Tag::getURIIdListByTag('unknowntag', self::UID, 0, 100, 0, 20001));
	}
}
