<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol;

use Dice\Dice;
use Friendica\App\BaseURL;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Post\UriGenerator;
use Friendica\Protocol\Feed;
use Friendica\Util\Profiler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class FeedMediaTypeTest extends TestCase
{
	private const VIMEO = '<link>https://vimeo.com/123</link><description>Vimeo &amp;amp; description</description><guid isPermaLink="false">tag:vimeo,2026-10-30:clip123</guid>'
		. '<media:content medium="video" duration="40"><media:player url="https://player.vimeo.com/video/123?h=abc"/>'
		. '<media:thumbnail height="540" width="960" url="https://i.vimeocdn.com/video/123.jpg"/><media:title>Video title</media:title></media:content>';

	private const DAILYMOTION = '<link>https://www.dailymotion.com/video/x123</link><description><![CDATA[Entry<br /><br />Dailymotion description]]></description><guid>x123</guid>'
		. '<media:thumbnail url="https://s1.dmcdn.net/v/123.jpg" height="1080" width="1920"/><media:player url="https://www.dailymotion.com/video/x123" height="270" width="480"/>'
		. '<media:group><media:content url="https://geo.dailymotion.com/player.html?video=x123" type="text/html" duration="594" width="480" height="270"/></media:group>';

	private const MEDIATHEK = '<link>https://video.example/tatort.mp4</link><description>Mediathek &amp;amp; description</description><guid isPermaLink="false">ZyPsarYss5uRU2B4=</guid><category>Tatort</category>'
		. '<enclosure url="https://video.example/tatort.mp4" length="1000" type="video/mp4"/><duration>2648</duration><websiteUrl>https://www.ardmediathek.de/video/abc</websiteUrl>';

	protected function setUp(): void
	{
		parent::setUp();

		$baseURL = $this->createStub(BaseURL::class);
		$baseURL->method('getHost')->willReturn('friendica.local');

		// Events are passed unchanged
		$eventDispatcher = $this->createStub(EventDispatcherInterface::class);
		$eventDispatcher->method('dispatch')->willReturnArgument(0);

		// Media data isn't fetched, the requests fail
		$httpClient = $this->createStub(ICanSendHttpRequests::class);

		// The image of the feed is valid, so the linked page isn't fetched
		$cache = $this->createStub(ICanCache::class);
		$cache->method('get')->willReturn([300, 300, 'mime' => 'image/png', 'blurhash' => 'LEHV6nWB2yk8pyo0adR*.7kCMdnj']);

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			LoggerInterface::class          => new NullLogger(),
			IManageConfigValues::class      => $this->createStub(IManageConfigValues::class),
			BaseURL::class                  => $baseURL,
			UriGenerator::class             => new UriGenerator($baseURL, new NullLogger()),
			Profiler::class                 => $this->createStub(Profiler::class),
			EventDispatcherInterface::class => $eventDispatcher,
			ICanSendHttpRequests::class     => $httpClient,
			ICanCache::class                => $cache,
			default                         => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	private static function rss(string $namespaces, string ...$items): string
	{
		return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" ' . $namespaces . '><channel><title>Feed</title><link>https://feed.example/</link><image><url>https://feed.example/logo.png</url></image>'
			. implode('', array_map(fn (string $item): string => '<item><title>Entry</title>' . $item . '</item>', $items))
			. '</channel></rss>';
	}

	private static function enclosure(string $type): string
	{
		return '<enclosure url="https://feed.example/media" length="1000" type="' . $type . '"/>';
	}

	public static function dataMediaType(): array
	{
		$itunes    = 'xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"';
		$oldItunes = 'xmlns:itunes="http://www.itunes.com/DTDs/Podcast-1.0.dtd"';
		$podcast   = 'xmlns:podcast="https://podcastindex.org/namespace/1.0"';
		$media     = 'xmlns:media="http://search.yahoo.com/mrss/"';

		$alternate = '<podcast:alternateEnclosure type="video/mp4" length="2000"><podcast:source uri="https://feed.example/video.mp4"/></podcast:alternateEnclosure>';

		return [
			'news feed' => [
				self::rss('', '<link>https://feed.example/1</link>', '<link>https://feed.example/2</link>'),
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
			'audio podcast with the old iTunes namespace' => [
				self::rss($oldItunes, self::enclosure('audio/mpeg'), self::enclosure('audio/mpeg')),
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
				self::rss($itunes, self::enclosure('audio/mpeg'), '<link>https://feed.example/1</link>', '<link>https://feed.example/2</link>'),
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
			'Vimeo channel' => [
				self::rss($media, self::VIMEO, self::VIMEO),
				Item::PT_DOCUMENT,
			],
			'channel without embeddable player' => [
				self::rss($media, self::DAILYMOTION, self::DAILYMOTION),
				Item::PT_ARTICLE,
			],
			'MediathekViewWeb search' => [
				self::rss('', self::MEDIATHEK, self::MEDIATHEK),
				Item::PT_VIDEO,
			],
			'MediathekViewWeb search with HLS videos' => [
				self::rss('', str_replace('video/mp4', 'application/vnd.apple.mpegurl', self::MEDIATHEK)),
				Item::PT_VIDEO,
			],
			'news feed with few video players' => [
				self::rss($media, self::VIMEO, '<link>https://feed.example/1</link>', '<link>https://feed.example/2</link>'),
				Item::PT_ARTICLE,
			],
			'feed with audio players' => [
				self::rss($media, '<media:content medium="audio"><media:player url="https://feed.example/player"/></media:content>'),
				Item::PT_ARTICLE,
			],
			'news feed with pictures' => [
				self::rss($media, '<media:content url="https://feed.example/1.jpg" medium="image"/>'),
				Item::PT_ARTICLE,
			],
			'audio podcast with video players' => [
				self::rss($itunes . ' ' . $media, self::enclosure('audio/mpeg') . self::VIMEO),
				Item::PT_AUDIO,
			],
		];
	}

	#[DataProvider('dataMediaType')]
	public function testMediaType(string $xml, int $expected): void
	{
		self::assertSame($expected, Feed::import($xml)['media-type']);
	}

	public static function dataDuration(): array
	{
		return [
			'seconds'       => ['3600', 3600],
			'minutes'       => ['01:30', 90],
			'hours'         => ['01:02:03', 3723],
			'fractions'     => ['90.5', 90],
			'empty'         => ['', null],
			'zero'          => ['0', null],
			'negative'      => ['-10', null],
			'invalid'       => ['1h', null],
			'too large'     => ['9999999999999999999:99', null],
			'above maximum' => ['4294967296', null],
		];
	}

	#[DataProvider('dataDuration')]
	public function testDuration(string $duration, ?int $expected): void
	{
		$xml = self::rss(
			'xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd"',
			'<guid>https://feed.example/episode</guid>' . self::enclosure('audio/mpeg') . '<itunes:duration>' . $duration . '</itunes:duration>',
		);

		self::assertSame($expected, Feed::import($xml)['items'][0]['attachments'][0]['duration'] ?? null);
	}

	public function testYouTubeVideo(): void
	{
		$xml = '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom">'
			. '<title>Channel</title><entry><id>yt:video:abc</id><yt:videoId>abc</yt:videoId><title>Video</title><link rel="alternate" href="https://www.youtube.com/watch?v=abc"/>'
			. '<media:group><media:title>Video title</media:title><media:thumbnail url="https://i.ytimg.com/vi/abc/hqdefault.jpg" width="480" height="360"/></media:group></entry></feed>';

		$attachments = Feed::import($xml)['items'][0]['attachments'];

		self::assertCount(1, $attachments);
		self::assertSame(PostMedia::TYPE_HTML, $attachments[0]['type']);
		self::assertSame('https://www.youtube.com/watch?v=abc', $attachments[0]['url']);
		self::assertSame('Video title', $attachments[0]['name']);
		self::assertSame('https://i.ytimg.com/vi/abc/hqdefault.jpg', $attachments[0]['preview']);
	}

	public function testVimeoVideo(): void
	{
		$item = Feed::import(self::rss('xmlns:media="http://search.yahoo.com/mrss/"', self::VIMEO))['items'][0];

		self::assertStringContainsString('Vimeo & description', $item['body']);
		self::assertCount(1, $item['attachments']);
		self::assertSame(PostMedia::TYPE_HTML, $item['attachments'][0]['type']);
		self::assertSame('https://vimeo.com/123', $item['attachments'][0]['url']);
		self::assertSame('Video title', $item['attachments'][0]['name']);
		self::assertSame('https://i.vimeocdn.com/video/123.jpg', $item['attachments'][0]['preview']);
		self::assertSame(40, $item['attachments'][0]['duration']);
		self::assertSame('video', $item['attachments'][0]['page-type']);
		self::assertSame('https://player.vimeo.com/video/123?h=abc', $item['attachments'][0]['player-url']);
		self::assertSame(960, $item['attachments'][0]['player-width']);
		self::assertSame(540, $item['attachments'][0]['player-height']);
	}

	public function testChannelWithoutEmbeddablePlayer(): void
	{
		$item = Feed::import(self::rss('xmlns:media="http://search.yahoo.com/mrss/"', self::DAILYMOTION))['items'][0];

		self::assertSame('https://www.dailymotion.com/video/x123', $item['plink']);
		self::assertSame([], $item['attachments']);
	}

	public function testMediathekVideo(): void
	{
		$item = Feed::import(self::rss('', self::MEDIATHEK))['items'][0];

		self::assertSame('https://www.ardmediathek.de/video/abc', $item['plink']);
		self::assertSame('Entry', $item['title']);
		self::assertStringContainsString('Mediathek & description', $item['body']);
		self::assertCount(1, $item['attachments']);
		self::assertSame(PostMedia::TYPE_VIDEO, $item['attachments'][0]['type']);
		self::assertSame('https://video.example/tatort.mp4', $item['attachments'][0]['url']);
		self::assertSame(2648, $item['attachments'][0]['duration']);
	}
}
