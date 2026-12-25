<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Twitter\Statuses;

use Friendica\Base\Capabilities\ICanCreateResponses;
use Friendica\Base\App\EarlyExitException;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Delivery\Module\Api\Twitter\Statuses\NetworkPublicTimeline;
use Friendica\Test\ApiTestCase;
use Friendica\Test\Util\AuthTestConfig;
use GuzzleHttp\Psr7\ServerRequest;

final class NetworkPublicTimelineTest extends ApiTestCase
{
	public function testApiStatusesNetworkpublicTimeline(): void
	{
		Renderer::registerTemplateEngine(\Friendica\Base\Render\FriendicaSmartyEngine::class);

		$request = (new ServerRequest('GET', 'https://friendica.local/api/statuses/networkpublic_timeline'))
			->withQueryParams(['max_id' => '20010']);

		$response = $this->createModule()->handleRequest($request);

		self::assertEquals(200, $response->getStatusCode());

		$json = $this->toJson($response);

		self::assertIsArray($json);
		self::assertNotEmpty($json);
		foreach ($json as $status) {
			self::assertStatus($status);
		}
	}

	public function testApiStatusesNetworkpublicTimelineWithNegativePage(): void
	{
		Renderer::registerTemplateEngine(\Friendica\Base\Render\FriendicaSmartyEngine::class);

		$request = (new ServerRequest('GET', 'https://friendica.local/api/statuses/networkpublic_timeline'))
			->withQueryParams(['page' => '-2']);

		$response = $this->createModule()->handleRequest($request);

		self::assertEquals(200, $response->getStatusCode());

		$json = $this->toJson($response);

		self::assertIsArray($json);
		self::assertNotEmpty($json);
		foreach ($json as $status) {
			self::assertStatus($status);
		}
	}

	public function testApiStatusesNetworkpublicTimelineWithRss(): void
	{
		$module = new NetworkPublicTimeline(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), [], [
			'extension' => ICanCreateResponses::TYPE_RSS,
		]);

		Renderer::registerTemplateEngine(\Friendica\Base\Render\FriendicaSmartyEngine::class);

		$request = (new ServerRequest('GET', 'https://friendica.local/api/statuses/networkpublic_timeline.rss'))
			->withQueryParams(['page' => '-2']);

		$response = $module->handleRequest($request);

		self::assertEquals(200, $response->getStatusCode());
		self::assertEquals(ICanCreateResponses::TYPE_RSS, $response->getHeaderLine(ICanCreateResponses::X_HEADER));

		self::assertXml((string) $response->getBody(), 'statuses');
	}

	public function testApiStatusesNetworkpublicTimelineWithUnallowedUser(): void
	{
		AuthTestConfig::$authenticated = false;

		$module = $this->createModule();

		$request = new ServerRequest('GET', 'https://friendica.local/api/statuses/networkpublic_timeline');

		try {
			$module->handleRequest($request);
			self::fail('Expected EarlyExitException');
		} catch (EarlyExitException $e) { // @phpstan-ignore catch.neverThrown
			self::assertEquals(401, $e->getResponse()->getStatusCode());

			$json = $this->toJson($e->getResponse());

			self::assertObjectHasProperty('error', $json);
		}
	}

	private function createModule(): NetworkPublicTimeline
	{
		return new NetworkPublicTimeline(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), []);
	}
}
