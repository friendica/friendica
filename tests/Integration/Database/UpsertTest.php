<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Database;

use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Core\Config\Model\DatabaseConfig;
use Friendica\Database\DBA;
use Friendica\Model\Contact\User;
use Friendica\Model\Post\Media;
use Friendica\Test\FixtureTestCase;

/**
 * Writing the same row twice updates it, the callers pass a unique key the database accepts
 */
final class UpsertTest extends FixtureTestCase
{
	private const UID        = 1042;
	private const PUBLIC_CID = 3043;
	private const URI_ID     = 20043;

	public function testConfigIsUpdated(): void
	{
		$config = $this->dice->create(DatabaseConfig::class);

		$config->set('upsert-test', 'key', 'first');
		$config->set('upsert-test', 'key', 'second');

		self::assertSame(1, DBA::count('config', ['cat' => 'upsert-test', 'k' => 'key']));
		self::assertSame('second', $config->get('upsert-test', 'key'));
	}

	public function testUserContactIsUpdated(): void
	{
		$contact = ['uid' => self::UID, 'uri-id' => self::URI_ID, 'url' => 'https://friendica.local/profile/othercontact'];

		self::assertTrue(User::insertForContactArray($contact + ['blocked' => true]));
		self::assertTrue(User::insertForContactArray($contact + ['blocked' => false]));

		$rows = DBA::selectToArray('user-contact', ['blocked'], ['uid' => self::UID, 'cid' => self::PUBLIC_CID]);
		self::assertSame([['blocked' => 0]], array_map(fn (array $row): array => ['blocked' => (int) $row['blocked']], $rows));
	}

	public function testMediaIsUpdatedWithAdditionalData(): void
	{
		$url = 'https://friendica.local/media/' . uniqid() . '.m3u8';

		self::assertTrue(Media::insert(['uri-id' => self::URI_ID, 'url' => $url, 'type' => PostMedia::TYPE_HLS]));
		self::assertTrue(Media::insert(['uri-id' => self::URI_ID, 'url' => $url, 'type' => PostMedia::TYPE_HLS], true));

		$rows = DBA::selectToArray('post-media', ['mimetype'], ['uri-id' => self::URI_ID, 'url' => $url]);
		self::assertSame([['mimetype' => 'application/vnd.apple.mpegurl']], $rows);
	}
}
