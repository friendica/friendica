<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Content\Conversation;

use Friendica\Content\Conversation\ConversationDataProvider;
use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Verb;
use Friendica\Protocol\Activity;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ConversationDataProviderTest extends FixtureTestCase
{
	// Public post 'https://friendica.local/objects/1' and the public contact "othercontact" in api.fixture.php
	private const URI_ID     = 20001;
	private const CONTACT_ID = 3043;
	// Private activities are only visible for users that have an own copy of them
	private const UID = 1042;

	/**
	 * @return array<string, array{int, int}>
	 */
	public static function dataLikes(): array
	{
		return [
			'public only'                   => [2, 0],
			'private only'                  => [0, 2],
			'public and private'            => [1, 2],
			'more private than names'       => [0, 51],
			'public and many private likes' => [2, 51],
			'more public than names'        => [51, 1],
		];
	}

	#[DataProvider('dataLikes')]
	public function testAllLikesAreCounted(int $public, int $private): void
	{
		$this->addLikes($public, Item::PUBLIC);
		$this->addLikes($private, Item::PRIVATE);
		Post\Counts::updateForPost(self::URI_ID, self::URI_ID);

		self::assertSame($public + $private, $this->getDisplayedLikes());
	}

	/**
	 * Old entries in post-counts can be too high, for example because they contain private activities
	 */
	#[DataProvider('dataLikes')]
	public function testOutdatedCountIsCorrected(int $public, int $private): void
	{
		$this->addLikes($public, Item::PUBLIC);
		$this->addLikes($private, Item::PRIVATE);
		Post\Counts::updateForPost(self::URI_ID, self::URI_ID);
		DBA::update('post-counts', ['count' => $public + $private + 1], ['uri-id' => self::URI_ID, 'vid' => Verb::getID(Activity::LIKE)]);

		self::assertSame($public + $private, $this->getDisplayedLikes());
	}

	private function addLikes(int $number, int $private): void
	{
		for ($i = 0; $i < $number; $i++) {
			DBA::insert('item-uri', ['uri' => 'https://friendica.local/objects/' . uniqid('like', true)]);
			$like = [
				'uri-id'        => DBA::lastInsertId(),
				'parent-uri-id' => self::URI_ID,
				'thr-parent-id' => self::URI_ID,
				'gravity'       => Item::GRAVITY_ACTIVITY,
				'network'       => Protocol::ACTIVITYPUB,
				'owner-id'      => self::CONTACT_ID,
				'author-id'     => self::CONTACT_ID,
				'causer-id'     => self::CONTACT_ID,
				'vid'           => Verb::getID(Activity::LIKE),
				'private'       => $private,
				'global'        => true,
			];
			DBA::insert('post', $like);
			DBA::insert('post-user', $like + ['uid' => 0, 'contact-id' => self::CONTACT_ID]);
			if ($private === Item::PRIVATE) {
				DBA::insert('post-user', $like + ['uid' => self::UID, 'contact-id' => self::CONTACT_ID]);
			}
		}
	}

	private function getDisplayedLikes(): int
	{
		$provider = $this->dice->create(ConversationDataProvider::class);
		$item     = $provider->fetchItemByUriId(self::URI_ID, self::UID);

		return $provider->getFlatTemplateData([$item], self::UID, false)[0]['responses']['like']['total'];
	}
}
