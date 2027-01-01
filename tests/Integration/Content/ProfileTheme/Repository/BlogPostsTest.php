<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\ProfileTheme\Repository;

use Friendica\Content\ProfileTheme\Repository\BlogPosts;
use Friendica\Core\Protocol;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Test\FixtureTestCase;

class BlogPostsTest extends FixtureTestCase
{
	private const UID        = 1042; // Local user from api.fixture.php.
	private const CONTACT_ID = 3042;

	public function testNavigationReachesPostsOfTheSameSecond(): void
	{
		$uriIds = [];
		foreach (['first', 'second', 'third'] as $body) {
			$id       = Item::insert(['uid' => self::UID, 'body' => $body, 'wall' => true, 'origin' => true, 'private' => Item::PUBLIC, 'network' => Protocol::DFRN]);
			$uriIds[] = DI::dba()->selectFirst('post-user', ['uri-id'], ['id' => $id])['uri-id'];
		}
		$condition = ['uri-id' => $uriIds, 'uid' => self::UID];
		// Own posts belong to the self contact, the fixture uses the public one
		DI::dba()->update('post-user', ['contact-id' => self::CONTACT_ID, 'received' => '2020-01-01 12:00:00'], $condition);
		DI::dba()->update('post-origin', ['received' => '2020-01-01 12:00:00'], $condition);

		$blogPosts = new BlogPosts(DI::dba());
		$guids     = array_column($blogPosts->select(self::UID, 0, 10, ['uri-id' => $uriIds]), 'guid', 'uri-id');
		self::assertSame(array_reverse($uriIds), array_keys($guids));

		$newer = $blogPosts->selectNewer(self::UID, '2020-01-01 12:00:00', $uriIds[1]);
		$older = $blogPosts->selectOlder(self::UID, '2020-01-01 12:00:00', $uriIds[1]);

		self::assertSame($guids[$uriIds[2]], $newer['guid']);
		self::assertSame($guids[$uriIds[0]], $older['guid']);
	}
}
