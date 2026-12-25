<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Util;

use Friendica\DI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Base\Util\ParseUrl;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * YouTube channels without a description contain the general description of YouTube
 */
class ParseUrlDescriptionTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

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

	public static function dataDescription(): array
	{
		$general = '<meta name="description" content="Share your videos with friends, family, and the world">';

		return [
			'description of the page' => [
				'<meta name="description" content="Episodes of a quiz show">',
				'Episodes of a quiz show',
			],
			'empty description in Twitter card and microdata' => [
				$general . '<meta name="twitter:description" content=""><meta itemprop="description" content="">',
				null,
			],
			'empty description only in the microdata' => [
				$general . '<meta itemprop="description" content="">',
				'Share your videos with friends, family, and the world',
			],
			'empty description only in the Twitter card' => [
				$general . '<meta name="twitter:description" content="">',
				'Share your videos with friends, family, and the world',
			],
			'Open Graph description' => [
				$general . '<meta name="twitter:description" content=""><meta itemprop="description" content=""><meta property="og:description" content="Own description">',
				'Own description',
			],
		];
	}

	#[DataProvider('dataDescription')]
	public function testDescription(string $meta, ?string $expected): void
	{
		$html = '<!DOCTYPE html><html><head><title>Channel</title><meta property="og:type" content="profile">' . $meta . '</head><body><p>Channel page</p></body></html>';
		$this->httpRequestHandler->setHandler(new MockHandler([new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html)]));

		$siteinfo = ParseUrl::getSiteinfo('https://198.51.100.1/channel/1', 'text/html');

		self::assertSame($expected, $siteinfo['text'] ?? null);
	}
}
