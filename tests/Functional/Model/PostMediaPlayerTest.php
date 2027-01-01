<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Post\Media;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Feeds of video platforms provide a player that is used when the linked page has none
 */
class PostMediaPlayerTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const URI_ID = 20001;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		// The remote server is an IP literal from TEST-NET-2, it needs no DNS entry
		DI::config()->set('system', 'block_private_addresses', false);
	}

	protected function tearDown(): void
	{
		$this->tearDownHandler();

		parent::tearDown();
	}

	private function insertVideo(string $head): array
	{
		$url = 'https://198.51.100.1/' . uniqid();

		$this->httpRequestHandler->setHandler(function (RequestInterface $request) use ($url, $head): PromiseInterface {
			if ((string) $request->getUri() !== $url) {
				return Create::promiseFor(new Response(404));
			}

			$html = '<!DOCTYPE html><html><head><title>Page title</title>' . $head . '</head><body><p>Page</p></body></html>';

			return Create::promiseFor(new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html));
		});

		Media::insert([
			'uri-id'        => self::URI_ID,
			'type'          => PostMedia::TYPE_HTML,
			'url'           => $url,
			'mimetype'      => 'text/html',
			'name'          => 'Video title',
			'preview'       => 'https://198.51.100.1/thumbnail.jpg',
			'page-type'     => 'video',
			'player-url'    => 'https://198.51.100.1/feed-player',
			'player-width'  => 960,
			'player-height' => 540,
		]);

		return DBA::selectFirst('post-media', ['name', 'preview', 'page-type', 'player-url', 'player-height'], ['uri-id' => self::URI_ID, 'url' => $url]);
	}

	public function testPlayerOfTheFeedIsUsedForPageWithoutPlayer(): void
	{
		self::assertEquals([
			'name'          => 'Video title',
			'preview'       => 'https://198.51.100.1/thumbnail.jpg',
			'page-type'     => 'video',
			'player-url'    => 'https://198.51.100.1/feed-player',
			'player-height' => 540,
		], $this->insertVideo('<meta property="og:type" content="profile">'));
	}

	public function testPlayerOfThePageIsPreferred(): void
	{
		$media = $this->insertVideo('<meta name="twitter:player" content="https://198.51.100.1/page-player"><meta name="twitter:player:height" content="360">');

		self::assertSame('Page title', $media['name']);
		self::assertSame('https://198.51.100.1/page-player', $media['player-url']);
		self::assertEquals(360, $media['player-height']);
	}
}
