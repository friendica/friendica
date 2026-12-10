<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Api;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\App\EarlyExitException;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Delivery\Module\Api\Mastodon\Trends\Links;
use Friendica\Delivery\Module\Api\Mastodon\Trends\Statuses;
use Friendica\Test\ApiTestCase;
use Friendica\Base\Util\DateTimeFormat;
use GuzzleHttp\Psr7\ServerRequest;

final class TrendsTest extends ApiTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		foreach ([20001 => Item::PUBLIC, 20003 => Item::PRIVATE, 20006 => Item::UNLISTED] as $uriId => $private) {
			DI::dba()->update('post-thread', ['created' => DateTimeFormat::utcNow(), 'commented' => DateTimeFormat::utcNow()], ['uri-id' => $uriId]);
			DI::dba()->update('post', ['private' => $private], ['uri-id' => $uriId]);
			DI::dba()->insert('post-media', ['uri-id' => $uriId, 'url' => 'https://example.com/' . $uriId, 'type' => 17, 'name' => 'name', 'description' => 'description']);
		}
	}

	public function testTrendingStatusesArePublicOnly(): void
	{
		$module = new Statuses(DI::config(), DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), []);

		self::assertSame(['20001'], array_column($this->request($module), 'id'));
	}

	public function testTrendingLinksArePublicOnly(): void
	{
		$module = new Links(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), []);

		self::assertSame(['https://example.com/20001'], array_column($this->request($module), 'url'));
	}

	private function request(BaseModule $module): array
	{
		try {
			$module->handleRequest(new ServerRequest('GET', '/api/v1/trends'));
		} catch (EarlyExitException $e) {
			return $this->toJson($e->getResponse());
		}

		self::fail('Expected EarlyExitException');
	}
}
