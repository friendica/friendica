<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Factory\Api\Friendica;

use Friendica\DI;
use Friendica\Factory\Api\Friendica\Activities;
use Friendica\Core\Protocol;
use Friendica\Model\Item;
use Friendica\Test\ApiTestCase;
use Friendica\Test\FixtureTestCase;

class ActivitiesTest extends FixtureTestCase
{
	// Post of the fixture
	private const URI_ID = 20001;
	// Unused item-uri id for the like of that post
	private const LIKE_URI_ID = 20900;
	// Id of the like verb in the fixture
	private const LIKE_VID = 401;

	protected function setUp(): void
	{
		parent::setUp();

		$this->insertLike();
	}

	public function testCreateFromUriId(): void
	{
		$result = (new Activities(DI::logger(), DI::twitterUser()))
			->createFromUriId(self::URI_ID, ApiTestCase::SELF_USER['uid']);

		self::assertCount(1, $result['like']);
		self::assertEquals(ApiTestCase::SELF_USER['cid'], $result['like'][0]['cid']);
		self::assertSame([], $result['dislike']);
		self::assertSame([], $result['attendyes']);
		self::assertSame([], $result['attendno']);
		self::assertSame([], $result['attendmaybe']);
	}

	public function testCreateFromUriIdAsXml(): void
	{
		$result = (new Activities(DI::logger(), DI::twitterUser()))
			->createFromUriId(self::URI_ID, ApiTestCase::SELF_USER['uid'], 'xml');

		self::assertEquals(ApiTestCase::SELF_USER['cid'], $result['friendica:like']['0:user']['cid']);
		self::assertArrayHasKey('friendica:dislike', $result);
		self::assertArrayHasKey('friendica:attendyes', $result);
		self::assertArrayHasKey('friendica:attendno', $result);
		self::assertArrayHasKey('friendica:attendmaybe', $result);
	}

	private function insertLike(): void
	{
		$like = [
			'uri-id'        => self::LIKE_URI_ID,
			'parent-uri-id' => self::URI_ID,
			'thr-parent-id' => self::URI_ID,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'owner-id'      => ApiTestCase::SELF_USER['id'],
			'author-id'     => ApiTestCase::SELF_USER['id'],
			'vid'           => self::LIKE_VID,
			'network'       => Protocol::DFRN,
			'visible'       => true,
		];

		DI::dba()->insert('item-uri', ['id' => self::LIKE_URI_ID, 'uri' => 'https://friendica.local/objects/like', 'guid' => 'like']);
		DI::dba()->insert('post', $like);
		DI::dba()->insert('post-user', $like + ['uid' => ApiTestCase::SELF_USER['uid'], 'contact-id' => ApiTestCase::SELF_USER['id']]);
	}
}
