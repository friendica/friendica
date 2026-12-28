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
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Friendica\Util\ParseUrl;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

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

	/**
	 * @return array<string, array{array<string, mixed>, array<string, string>}>
	 */
	public static function dataProfilePage(): array
	{
		$person = ['@type' => 'Person', 'name' => 'Name', 'identifier' => 'did:web:198.51.100.1', 'description' => 'Text', 'image' => 'https://198.51.100.1/avatar.png'];
		$parsed = ['name' => 'Name', 'did' => 'did:web:198.51.100.1', 'description' => 'Text', 'image' => 'https://198.51.100.1/avatar.png'];

		return [
			'texts'           => [['dateCreated' => '2026-01-01T00:00:00Z', 'mainEntity' => $person], ['created' => '2026-01-01 00:00:00'] + $parsed],
			'date list'       => [['dateCreated' => ['2026-01-01'], 'mainEntity' => $person], $parsed],
			'name list'       => [['mainEntity' => ['name' => ['Name']] + $person], array_diff_key($parsed, ['name' => ''])],
			'identifier list' => [['mainEntity' => ['identifier' => ['did:web:other.example']] + $person], $parsed],
			'type list'       => [['mainEntity' => ['@type' => ['Person']] + $person], ['did' => 'did:web:198.51.100.1']],
		];
	}

	/**
	 * @param array<string, mixed>  $jsonld
	 * @param array<string, string> $expected
	 */
	#[DataProvider('dataProfilePage')]
	public function testProfilePage(array $jsonld, array $expected): void
	{
		$siteinfo = $this->profileSiteinfo($jsonld, ['at://198.51.100.1']);

		self::assertSame('Profile', $siteinfo['title']);
		self::assertEquals(['handle' => '198.51.100.1'] + $expected, $siteinfo['atprotocol']);
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function dataInvalidAlsoKnownAs(): array
	{
		return [
			'other handle' => [['at://other.example']],
			'empty list'   => [[]],
			'text'         => ['at://198.51.100.1'],
			'object'       => [['handle' => 'at://198.51.100.1']],
			'missing'      => [null],
		];
	}

	#[DataProvider('dataInvalidAlsoKnownAs')]
	public function testProfilePageWithInvalidDidDocument(mixed $alsoKnownAs): void
	{
		$siteinfo = $this->profileSiteinfo(['mainEntity' => ['@type' => 'Person', 'name' => 'Name']], $alsoKnownAs);

		self::assertSame('Profile', $siteinfo['title']);
		self::assertArrayNotHasKey('atprotocol', $siteinfo);
	}

	/**
	 * @param array<string, mixed> $jsonld
	 */
	private function profileSiteinfo(array $jsonld, mixed $alsoKnownAs): array
	{
		$html = '<!DOCTYPE html><html><head><title>Profile</title><meta property="profile:username" content="198.51.100.1">'
			. '<link rel="alternate" href="at://did:web:198.51.100.1/app.bsky.actor.profile/self"><script type="application/ld+json">'
			. json_encode(['@type' => 'ProfilePage'] + $jsonld, JSON_THROW_ON_ERROR) . '</script></head><body><p>Page</p></body></html>';

		$this->httpRequestHandler->setHandler(fn (RequestInterface $request): PromiseInterface => Create::promiseFor(match ($request->getUri()->getPath()) {
			'/profile/1'            => new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], $html),
			'/.well-known/did.json' => new Response(200, ['Content-Type' => 'application/json'], json_encode(['id' => 'did:web:198.51.100.1', 'alsoKnownAs' => $alsoKnownAs], JSON_THROW_ON_ERROR)),
			default                 => new Response(404),
		}));

		return ParseUrl::getSiteinfo('https://198.51.100.1/profile/1', 'text/html');
	}
}
