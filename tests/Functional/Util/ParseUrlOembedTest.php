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
use Friendica\Util\ParseUrl;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

final class ParseUrlOembedTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const PAGE  = 'https://198.51.100.1/video/1';
	private const VIDEO = [
		'type'         => 'video',
		'provider_url' => 'https://198.51.100.1/',
		'html'         => '<iframe src="https://198.51.100.1/embed/1"></iframe>',
		'width'        => 640,
		'height'       => 360,
	];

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

	private function siteinfo(array $oembed): array
	{
		$html = '<!DOCTYPE html><html><head><title>Video</title>'
			. '<link rel="alternate" type="application/json+oembed" href="https://198.51.100.1/oembed?format=json"></head><body><p>Page</p></body></html>';

		$this->httpRequestHandler->setHandler(fn (RequestInterface $request): PromiseInterface => Create::promiseFor(match ($request->getUri()->getPath()) {
			'/video/1' => new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html),
			'/oembed'  => new Response(200, ['Content-Type' => 'application/json'], json_encode($oembed, JSON_THROW_ON_ERROR)),
			default    => new Response(404),
		}));

		return ParseUrl::getSiteinfo(self::PAGE, 'text/html');
	}

	/**
	 * @return array<string, array{string, array<int|string, string>, ?string}>
	 */
	public static function dataUnexpectedTypes(): array
	{
		$player = 'https://198.51.100.1/embed/1';

		return [
			'html'        => ['html', ['<iframe src="https://198.51.100.1/embed/2"></iframe>'], null],
			'iframe_url'  => ['iframe_url', ['https://198.51.100.1/embed/2'], $player],
			'image'       => ['image', ['url' => 'https://198.51.100.1/preview.png'], $player],
			'author'      => ['author', ['name' => 'Author'], $player],
			'upload_date' => ['upload_date', ['2026-01-01'], $player],
			'type'        => ['type', ['video'], null],
		];
	}

	/**
	 * @param array<int|string, string> $value
	 */
	#[DataProvider('dataUnexpectedTypes')]
	public function testUnexpectedTypesAreIgnored(string $field, array $value, ?string $player): void
	{
		$siteinfo = $this->siteinfo([$field => $value] + self::VIDEO);

		self::assertSame('Video', $siteinfo['title']);
		self::assertSame($player, $siteinfo['player']['embed'] ?? null);
		self::assertArrayNotHasKey('image', $siteinfo);
		self::assertArrayNotHasKey('author_name', $siteinfo);
		self::assertArrayNotHasKey('published', $siteinfo);
	}

	public function testPlainValuesAreUsed(): void
	{
		$siteinfo = $this->siteinfo(['author_name' => 'Author'] + self::VIDEO);

		self::assertSame('Author', $siteinfo['author_name']);
		self::assertSame(['embed' => 'https://198.51.100.1/embed/1', 'width' => 640, 'height' => 360], $siteinfo['player']);
	}
}
