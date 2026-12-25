<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\ItemURI;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Delivery\Protocol\ActivityPub\Receiver;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\JsonLD;
use PHPUnit\Framework\Attributes\DataProvider;

class ReceiverTest extends FixtureTestCase
{
	private const ACTOR = 'https://friendica.local/profile/selfcontact';

	private const TARGET = 'https://remote.example/objects/unknown';

	public static function dataUndoOfUnknownTarget(): array
	{
		return [
			'like'     => ['Like', false],
			'dislike'  => ['Dislike', false],
			'announce' => ['Announce', false],
			'follow'   => ['Follow', true],
		];
	}

	#[DataProvider('dataUndoOfUnknownTarget')]
	public function testUndoOnlyFetchesTheTargetWhenItsTypeMatters(string $type, bool $expected): void
	{
		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => 'https://friendica.local/activities/undo/1',
			'type'     => 'Undo',
			'actor'    => self::ACTOR,
			'object'   => [
				'id'     => 'https://friendica.local/activities/undone/1',
				'type'   => $type,
				'actor'  => self::ACTOR,
				'object' => self::TARGET,
			],
		]);

		$trustSource = true;
		Receiver::prepareObjectData($activity, 0, true, $trustSource);

		// Every fetch attempt leaves a cache entry, even a failed one
		$cached = DI::cache()->get(Processor::CACHEKEY_FETCH_ACTIVITY . '0:' . hash('sha256', self::TARGET));

		self::assertSame($expected, $cached !== null);
	}

	public function testUndoRemovesALikeOnAStoredPost(): void
	{
		$uri  = 'https://friendica.local/activities/like/1';
		$post = [
			'uri-id'        => ItemURI::insert(['uri' => $uri, 'guid' => 'undo-like-test-guid']),
			'parent-uri-id' => 20001,
			'thr-parent-id' => 20001,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'network'       => Protocol::ACTIVITYPUB,
			'owner-id'      => 3048, // selfcontact (public)
			'author-id'     => 3048, // selfcontact (public)
			'causer-id'     => 3048, // selfcontact (public)
			'vid'           => 401,  // like
			'private'       => Item::PUBLIC,
			'visible'       => 1,
			'deleted'       => 0,
		];
		DBA::insert('post', $post);
		DBA::insert('post-user', $post + ['uid' => 0, 'contact-id' => 3048]);

		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => 'https://friendica.local/activities/undo/1',
			'type'     => 'Undo',
			'actor'    => self::ACTOR,
			'object'   => ['id' => $uri, 'type' => 'Like', 'actor' => self::ACTOR, 'object' => 'https://friendica.local/objects/1'],
		]);

		Receiver::processActivity($activity, '', 0, true, true, [self::ACTOR]);

		self::assertTrue(DBA::exists('post-user', ['uri-id' => $post['uri-id'], 'deleted' => true]));
	}
}
