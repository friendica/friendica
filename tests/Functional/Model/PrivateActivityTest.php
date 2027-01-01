<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Core\EarlyExitException;
use Friendica\Factory\Api\Friendica\Activities;
use Friendica\Factory\Api\Mastodon\Status as MastodonStatus;
use Friendica\Factory\Api\Twitter\Status as TwitterStatus;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\Api\Friendica\Statuses\DislikedBy;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Security\BasicAuth;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A private activity on a public post is stored for its recipients and as a public copy with uid = 0.
 */
class PrivateActivityTest extends FixtureTestCase
{
	private const UID     = 1042;
	private const ITEM_ID = 1501;
	private const URI_ID  = 20001;

	// Post of othercontact
	private const OTHER_ITEM_ID = 1503;

	/**
	 * @return int URI-ID of the activity
	 */
	private function addPrivateActivity(string $verb): int
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, $verb, self::UID, '<3043>'));

		$activity = Post::selectFirst(['uri-id'], ['thr-parent-id' => self::URI_ID, 'gravity' => Item::GRAVITY_ACTIVITY, 'uid' => 0, 'private' => Item::PRIVATE]);
		self::assertIsArray($activity);

		return $activity['uri-id'];
	}

	/**
	 * @return array<string, array{class-string<MastodonStatus>|class-string<TwitterStatus>}>
	 */
	public static function dataStatusFactories(): array
	{
		return [
			'mastodon' => [MastodonStatus::class],
			'twitter'  => [TwitterStatus::class],
		];
	}

	/**
	 * @param class-string<MastodonStatus>|class-string<TwitterStatus> $class
	 */
	#[DataProvider('dataStatusFactories')]
	public function testPrivateLikeIsReadableWithAnOwnCopy(string $class): void
	{
		$uriId = $this->addPrivateActivity('like');

		self::assertSame($uriId, (int) $this->dice->create($class)->createFromUriId($uriId, self::UID)->toArray()['id']);
	}

	/**
	 * @param class-string<MastodonStatus>|class-string<TwitterStatus> $class
	 */
	#[DataProvider('dataStatusFactories')]
	public function testPrivateLikeIsNotReadableForGuests(string $class): void
	{
		$uriId = $this->addPrivateActivity('like');

		$this->expectException(NotFoundException::class);

		$this->dice->create($class)->createFromUriId($uriId);
	}

	public function testFriendicaActivitiesContainPrivateLikeOnlyWithAnOwnCopy(): void
	{
		$this->addPrivateActivity('like');

		$activities = $this->dice->create(Activities::class);

		self::assertCount(1, $activities->createFromUriId(self::URI_ID, self::UID)['like']);
		self::assertSame([], $activities->createFromUriId(self::URI_ID, 0)['like']);
		self::assertSame([], $activities->createFromUriId(self::URI_ID, self::UID + 1)['like']);
	}

	public function testFriendicaActivitiesContainPublicLikeOnce(): void
	{
		self::assertTrue(Item::performActivity(self::ITEM_ID, 'like', self::UID));

		$activities = $this->dice->create(Activities::class);

		self::assertCount(1, $activities->createFromUriId(self::URI_ID, self::UID)['like']);
		self::assertCount(1, $activities->createFromUriId(self::URI_ID, 0)['like']);
	}

	public function testPrivateDislikeIsListedWithAnOwnCopy(): void
	{
		$this->addPrivateActivity('dislike');

		self::assertCount(1, $this->getDislikedBy(self::UID));
	}

	public function testPrivateDislikeIsNotListedForGuests(): void
	{
		$this->addPrivateActivity('dislike');

		self::assertSame([], $this->getDislikedBy(0));
	}

	public function testWithdrawnReshareIsNotListed(): void
	{
		$cid   = Contact::getPublicIdByUserId(self::UID);
		$count = fn (): int => Contact::countNewThreadsFromId($cid, self::UID, '2000-01-01 00:00:00');

		$before = $count();

		self::assertTrue(Item::performActivity(self::OTHER_ITEM_ID, 'announce', self::UID));
		self::assertSame($before + 1, $count());

		self::assertTrue(Item::performActivity(self::OTHER_ITEM_ID, 'unannounce', self::UID));
		self::assertSame($before, $count());
	}

	private function getDislikedBy(int $uid): array
	{
		BasicAuth::setCurrentUserID($uid);

		try {
			$this->dice->create(DislikedBy::class, [[], ['id' => self::URI_ID]])->handleRequest(new ServerRequest('GET', 'https://friendica.local/'));
		} catch (EarlyExitException $exit) {
			return json_decode((string) $exit->getResponse()->getBody(), true);
		} finally {
			BasicAuth::setCurrentUserID();
		}

		self::fail('Expected an early exit');
	}
}
