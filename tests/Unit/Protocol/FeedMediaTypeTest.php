<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol;

use Dice\Dice;
use DOMDocument;
use DOMXPath;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Protocol\ActivityNamespace;
use Friendica\Protocol\Feed;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;

class FeedMediaTypeTest extends TestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		// Unknown mimetypes are logged
		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			LoggerInterface::class => new NullLogger(),
			default                => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	private static function rss(string $namespaces, string ...$items): string
	{
		return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" ' . $namespaces . '><channel><title>Feed</title><link>https://feed.example/</link>'
			. implode('', array_map(fn (string $item): string => '<item><title>Entry</title>' . $item . '</item>', $items))
			. '</channel></rss>';
	}

	private static function enclosure(string $type): string
	{
		return '<enclosure url="https://feed.example/media" length="1000" type="' . $type . '"/>';
	}

	public static function dataMediaType(): array
	{
		$itunes  = 'xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"';
		$podcast = 'xmlns:podcast="https://podcastindex.org/namespace/1.0"';

		$alternate = '<podcast:alternateEnclosure type="video/mp4" length="2000"><podcast:source uri="https://feed.example/video.mp4"/></podcast:alternateEnclosure>';

		return [
			'news feed' => [
				self::rss('', '<description>Text</description>', '<description>Text</description>'),
				Item::PT_ARTICLE,
			],
			'news feed with video enclosures' => [
				self::rss('', self::enclosure('video/mp4'), self::enclosure('video/mp4')),
				Item::PT_ARTICLE,
			],
			'audio podcast' => [
				self::rss($itunes, self::enclosure('audio/mpeg'), self::enclosure('audio/mpeg')),
				Item::PT_AUDIO,
			],
			'video podcast' => [
				self::rss($itunes, self::enclosure('video/mp4'), self::enclosure('video/mp4')),
				Item::PT_VIDEO,
			],
			'HLS podcast' => [
				self::rss($podcast, self::enclosure('application/x-mpegURL'), self::enclosure('application/x-mpegURL')),
				Item::PT_VIDEO,
			],
			'audio podcast with alternate video' => [
				self::rss($podcast, self::enclosure('audio/mpeg') . $alternate, self::enclosure('audio/mpeg') . $alternate),
				Item::PT_VIDEO,
			],
			'podcast feed with few episodes' => [
				self::rss($itunes, self::enclosure('audio/mpeg'), '<description>Text</description>', '<description>Text</description>'),
				Item::PT_ARTICLE,
			],
			'podcast with mostly audio episodes' => [
				self::rss($itunes, self::enclosure('audio/mpeg'), self::enclosure('audio/mpeg'), self::enclosure('video/mp4')),
				Item::PT_AUDIO,
			],
			'podcast without entries' => [
				self::rss($itunes),
				Item::PT_ARTICLE,
			],
			'YouTube channel' => [
				'<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns="http://www.w3.org/2005/Atom">'
				. '<title>Channel</title><entry><yt:videoId>abc</yt:videoId><title>Video</title><link rel="alternate" href="https://www.youtube.com/watch?v=abc"/></entry></feed>',
				Item::PT_DOCUMENT,
			],
		];
	}

	#[DataProvider('dataMediaType')]
	public function testMediaType(string $xml, int $expected): void
	{
		$doc = new DOMDocument();
		$doc->loadXML($xml);

		$xpath = new DOMXPath($doc);
		$xpath->registerNamespace('atom', ActivityNamespace::ATOM1);
		$xpath->registerNamespace('itunes', 'http://www.itunes.com/dtds/podcast-1.0.dtd');
		$xpath->registerNamespace('podcast', (new ReflectionMethod(Feed::class, 'getPodcastNamespace'))->invoke(null, $doc) ?? 'https://podcastindex.org/namespace/1.0');

		$entries = $xpath->query('/rss/channel/item');
		if ($entries->length === 0) {
			$entries = $xpath->query('/atom:feed/atom:entry');
		}

		$podcast = (new ReflectionMethod(Feed::class, 'getPodcastChannel'))->invoke(null, $doc, $xpath);
		$youtube = $doc->documentElement->lookupPrefix('http://www.youtube.com/xml/schemas/2015') !== null;

		self::assertSame($expected, (new ReflectionMethod(Feed::class, 'getMediaType'))->invoke(null, $xpath, $entries, 'atom', $podcast, $youtube));
	}
}
