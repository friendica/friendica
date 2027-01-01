<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Util;

use Friendica\DI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\ParseUrl;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The icon of a page is used as the avatar of feeds without a usable image
 */
class ParseUrlIconTest extends MockedTestCase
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

	public static function dataIcon(): array
	{
		return [
			'no icon' => [
				'<link rel="stylesheet" href="/style.css">',
				null,
			],
			'largest icon' => [
				'<link rel="apple-touch-icon" sizes="76x76" href="/touch.png"><link rel="icon" sizes="96x96" href="/96.png"><link rel="icon" sizes="16x16" href="/16.png">',
				'https://198.51.100.1/96.png',
			],
			'several sizes' => [
				'<link rel="icon" sizes="96x96" href="/96.png"><link rel="icon" sizes="16x16 128x128" href="/multi.png">',
				'https://198.51.100.1/multi.png',
			],
			'touch icon without size' => [
				'<link rel="icon" sizes="32x32" href="/32.png"><link rel="apple-touch-icon" href="/touch.png">',
				'https://198.51.100.1/touch.png',
			],
			'shortcut icon without size' => [
				'<link rel="Shortcut Icon" href="https://198.51.100.2/icon.png">',
				'https://198.51.100.2/icon.png',
			],
			'icon without scheme' => [
				'<link rel="icon" href="//198.51.100.2/icon.png">',
				'https://198.51.100.2/icon.png',
			],
			'relative link' => [
				'<link rel="icon" href="icon.png">',
				'https://198.51.100.1/channel/icon.png',
			],
			'invalid link' => [
				'<link rel="icon" href="http://:80">',
				null,
			],
			'SVG, ICO and embedded icons are skipped' => [
				'<link rel="icon" sizes="any" type="image/svg+xml" href="/icon"><link rel="icon" href="/icon.svg?v=1"><link rel="icon" href="/favicon.ico"><link rel="icon" href="data:image/png;base64,AAAA">',
				null,
			],
			'mask icon is skipped' => [
				'<link rel="mask-icon" href="/mask.png">',
				null,
			],
		];
	}

	#[DataProvider('dataIcon')]
	public function testIcon(string $links, ?string $expected): void
	{
		$html = '<!DOCTYPE html><html><head><title>Page</title>' . $links . '</head><body><p>Page</p></body></html>';
		$this->httpRequestHandler->setHandler(new MockHandler([new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html)]));

		$siteinfo = ParseUrl::getSiteinfo('https://198.51.100.1/channel/1', 'text/html');

		self::assertSame($expected, $siteinfo['icon'] ?? null);
	}
}
