<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon\Statuses;

use Friendica\Delivery\Http\Router;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\App\EarlyExitException;
use Friendica\Base\Queue\Worker;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Delivery\Module\Api\Mastodon\Statuses;
use Friendica\Test\ApiTestCase;
use GuzzleHttp\Psr7\ServerRequest;

final class EditTagCloudTest extends ApiTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->useHttpMethod(Router::PUT);
	}

	public function testEditClearsTheTagCloudAfterTheTagsAreStored(): void
	{
		$postId = Item::insert(['uid' => self::SELF_USER['uid'], 'body' => 'A post with an #oldtag'], Worker::PRIORITY_HIGH);
		$uriId  = Post::selectFirst(['uri-id'], ['id' => $postId])['uri-id'];

		$storedTags = [];

		$cache = $this->createMock(ICanCache::class);
		$cache->expects(self::once())->method('delete')->with(Tag::TAG_CLOUD_CACHE_KEY . self::SELF_USER['uid'])
			->willReturnCallback(function () use (&$storedTags, $uriId): bool {
				$storedTags = array_column(Tag::getByURIId($uriId, [Tag::HASHTAG]), 'name');
				return true;
			});

		$module  = $this->dice->create(Statuses::class, [$cache, ['REQUEST_METHOD' => Router::PUT], ['id' => $uriId]]);
		$request = (new ServerRequest('PUT', 'https://friendica.local/api/v1/statuses/' . $uriId))->withParsedBody(['status' => 'A post with a #newtag']);

		try {
			$response = $module->handleRequest($request);
		} catch (EarlyExitException $e) {
			$response = $e->getResponse();
		}

		self::assertSame(200, $response->getStatusCode());
		self::assertSame(['newtag'], $storedTags);
	}
}
