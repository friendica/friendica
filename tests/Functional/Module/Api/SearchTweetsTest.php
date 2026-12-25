<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Api;

use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Delivery\Module\Api\Twitter\Search\Tweets;
use Friendica\Test\ApiTestCase;
use GuzzleHttp\Psr7\ServerRequest;

final class SearchTweetsTest extends ApiTestCase
{
	public function testHashtagSearchHidesForeignNonPublicPosts(): void
	{
		DI::dba()->insert('tag', ['id' => 1, 'name' => 'portable']);
		foreach ([20001, 20002, 20003, 20004] as $uriId) {
			DI::dba()->insert('post-tag', ['uri-id' => $uriId, 'type' => 1, 'tid' => 1]);
		}

		// 20001 stays public, 20002 is the own private post
		DI::dba()->update('post-user', ['private' => Item::PRIVATE], ['uri-id' => 20002]);
		// 20003 and 20004 belong to somebody else
		DI::dba()->delete('post-user', ['uri-id' => [20003, 20004], 'uid' => self::SELF_USER['uid']]);
		DI::dba()->update('post-user', ['private' => Item::PRIVATE], ['uri-id' => 20003]);
		DI::dba()->update('post-user', ['private' => Item::UNLISTED], ['uri-id' => 20004]);

		$response = (new Tweets(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), [], ['extension' => 'json']))
			->handleRequest((new ServerRequest('GET', '/api/search/tweets'))->withQueryParams(['q' => '#portable']));

		self::assertEqualsCanonicalizing([20001, 20002], array_column($this->toJson($response), 'id'));
	}
}
