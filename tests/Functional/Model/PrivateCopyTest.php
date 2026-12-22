<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Protocol\DFRN;
use Friendica\Test\FixtureTestCase;

/**
 * A private comment in a public thread is stored for its recipient and as a shared copy with uid = 0.
 */
class PrivateCopyTest extends FixtureTestCase
{
	private const OWNER = 1042;
	private const OTHER = 1043;

	private const THREAD  = 20001;
	private const COMMENT = 20002;

	private string $body;

	protected function setUp(): void
	{
		parent::setUp();

		foreach ([self::THREAD, self::COMMENT] as $uriId) {
			if (!DI::dba()->exists('post-user', ['uri-id' => $uriId, 'uid' => 0])) {
				$row = DI::dba()->selectFirst('post-user', [], ['uri-id' => $uriId, 'uid' => self::OWNER]);
				unset($row['id']);
				$row['uid']        = 0;
				$row['contact-id'] = $row['author-id'];
				DI::dba()->insert('post-user', $row);
			}
		}

		DI::dba()->update('post-user', ['private' => Item::PRIVATE], ['uri-id' => self::COMMENT]);

		$this->body = Post::selectFirst(['body'], ['uri-id' => self::COMMENT, 'uid' => self::OWNER])['body'];
		self::assertTrue(Post::exists(['uri-id' => self::COMMENT, 'uid' => 0, 'private' => Item::PRIVATE]));
	}

	public function testRecipientCanReadPrivateComment(): void
	{
		self::assertSame((string) self::COMMENT, DI::mstdnStatus()->createFromUriId(self::COMMENT, self::OWNER)->toArray()['id']);
		self::assertSame(self::COMMENT, DI::twitterStatus()->createFromUriId(self::COMMENT, self::OWNER)->toArray()['id']);
	}

	public function testPublicPostStaysReadable(): void
	{
		self::assertSame((string) self::THREAD, DI::mstdnStatus()->createFromUriId(self::THREAD)->toArray()['id']);
	}

	public function testAnonymousCanNotReadPrivateCommentViaMastodonApi(): void
	{
		$this->expectException(NotFoundException::class);

		DI::mstdnStatus()->createFromUriId(self::COMMENT);
	}

	public function testOtherUserCanNotReadPrivateCommentViaMastodonApi(): void
	{
		$this->expectException(NotFoundException::class);

		DI::mstdnStatus()->createFromUriId(self::COMMENT, self::OTHER);
	}

	public function testOtherUserCanNotReadPrivateCommentViaTwitterApi(): void
	{
		$this->expectException(NotFoundException::class);

		DI::twitterStatus()->createFromUriId(self::COMMENT, self::OTHER);
	}

	public function testConversationFeedOmitsPrivateComment(): void
	{
		self::assertNotEmpty($this->body);

		$feed = DFRN::itemFeed(self::THREAD, 0, true);

		self::assertStringContainsString('<entry', $feed);
		self::assertStringNotContainsString($this->body, $feed);
	}
}
