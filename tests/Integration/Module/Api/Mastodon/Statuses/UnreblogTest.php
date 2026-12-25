<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon\Statuses;

use Friendica\Delivery\Http\Router;
use Friendica\Base\App\EarlyExitException;
use Friendica\Domain\Contact\Protocol;
use Friendica\DI;
use Friendica\Delivery\Module\Api\Mastodon\Statuses\Unreblog;
use Friendica\Test\ApiTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;

/**
 * Diaspora reshares are quote posts with an empty body, unsharing deletes that post.
 */
class UnreblogTest extends ApiTestCase
{
	private const RESHARED_URI_ID = 20006; // Thread 6 of user 1042 in api.fixture.php.
	private const RESHARE_URI_ID  = 20003; // Thread 3 of user 1042, turned into the reshare.
	private const RESHARE_ID      = 1503;

	protected function setUp(): void
	{
		parent::setUp();
		$this->useHttpMethod(Router::POST);

		DI::dba()->update('post-user', ['network' => Protocol::DIASPORA], ['uri-id' => self::RESHARED_URI_ID]);
	}

	private function addReshare(): void
	{
		DI::dba()->insert('post-quote', ['uri-id' => self::RESHARE_URI_ID, 'quote-uri-id' => self::RESHARED_URI_ID]);
		DI::dba()->update('post-content', ['body' => ''], ['uri-id' => self::RESHARE_URI_ID]);
	}

	private function unreblog(): ResponseInterface
	{
		$module = new Unreblog(DI::postDeletion(), DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), [], ['id' => self::RESHARED_URI_ID]);
		try {
			return $module->handleRequest(new ServerRequest(Router::POST, DI::baseUrl() . '/api/v1/statuses/' . self::RESHARED_URI_ID . '/unreblog'));
		} catch (EarlyExitException $exception) {
			return $exception->getResponse();
		}
	}

	public function testUnreblogDeletesTheDiasporaReshare(): void
	{
		$this->addReshare();

		$response = $this->unreblog();

		self::assertSame(200, $response->getStatusCode());
		self::assertTrue(DI::dba()->exists('post-user', ['id' => self::RESHARE_ID, 'deleted' => true]));
		self::assertFalse(DI::dba()->exists('post-user', ['uri-id' => self::RESHARED_URI_ID, 'deleted' => true]));
	}

	public function testUnreblogWithoutReshareIsNotFound(): void
	{
		$response = $this->unreblog();

		self::assertSame(404, $response->getStatusCode());
		self::assertFalse(DI::dba()->exists('post-user', ['deleted' => true]));
	}
}
