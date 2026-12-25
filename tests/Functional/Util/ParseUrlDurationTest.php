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
 * Video pages (e.g. YouTube) contain the duration of the video in their metadata
 */
class ParseUrlDurationTest extends MockedTestCase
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

	public static function dataDuration(): array
	{
		return [
			'microdata' => [
				'<meta itemprop="duration" content="PT3M34S">',
				214,
			],
			'Open Graph' => [
				'<meta property="og:video:duration" content="253">',
				253,
			],
			'Open Graph is preferred' => [
				'<meta property="video:duration" content="253"><meta itemprop="duration" content="PT3M34S">',
				253,
			],
			'invalid microdata' => [
				'<meta itemprop="duration" content="3:34">',
				null,
			],
			'invalid Open Graph' => [
				'<meta property="og:video:duration" content="3:34">',
				null,
			],
			'no duration' => [
				'',
				null,
			],
		];
	}

	#[DataProvider('dataDuration')]
	public function testDuration(string $meta, ?int $expected): void
	{
		$html = '<!DOCTYPE html><html><head><title>Video</title><meta property="og:title" content="Video">' . $meta . '</head><body><p>Video page</p></body></html>';
		$this->httpRequestHandler->setHandler(new MockHandler([new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html)]));

		$siteinfo = ParseUrl::getSiteinfo('https://198.51.100.1/watch?v=1', 'text/html');

		self::assertSame($expected, $siteinfo['duration'] ?? null);
	}
}
