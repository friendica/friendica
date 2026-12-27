<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Util;

use Friendica\Content\PageInfo;
use Friendica\DI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Friendica\Util\ParseUrl;
use PHPUnit\Framework\Attributes\DataProvider;

final class ParseUrlJsonLdTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const PAGE = 'https://198.51.100.1/article/1';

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

	private function siteinfo(array $jsonld): array
	{
		$html = '<!DOCTYPE html><html><head><title>Article</title><script type="application/ld+json">'
			. json_encode(['@context' => 'https://schema.org'] + $jsonld, JSON_THROW_ON_ERROR) . '</script></head><body><p>Page</p></body></html>';

		$this->httpRequestHandler->setHandler(new MockHandler(array_fill(0, 5, new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html))));

		return ParseUrl::getSiteinfo(self::PAGE, 'text/html');
	}

	/**
	 * @return array<string, array{mixed, string[]}>
	 */
	public static function dataKeywords(): array
	{
		return [
			'list of texts'        => [['one', 'two'], ['one', 'two']],
			'list of terms'        => [[['@type' => 'DefinedTerm', 'name' => 'one'], 'two'], ['one', 'two']],
			'single term'          => [['@type' => 'DefinedTerm', 'name' => 'one'], ['one']],
			'term without a name'  => [['one', ['@type' => 'DefinedTerm']], ['one']],
			'term with wrong name' => [['one', ['@type' => 'DefinedTerm', 'name' => ['two']]], ['one']],
		];
	}

	/**
	 * @param string[] $expected
	 */
	#[DataProvider('dataKeywords')]
	public function testKeywords(mixed $keywords, array $expected): void
	{
		$siteinfo = $this->siteinfo(['@type' => 'NewsArticle', 'headline' => 'Article', 'keywords' => $keywords]);

		self::assertSame($expected, array_values(array_unique($siteinfo['keywords'])));
		self::assertStringContainsString(']one[/url]', PageInfo::getFooterFromData($siteinfo));
	}
}
