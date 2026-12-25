<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Model\Post;

use Friendica\Domain\Post\Media;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MediaTest extends TestCase
{
	public static function dataRemoveImagesByUrl(): array
	{
		$full    = 'https://example.org/photo/abc-0.png';
		$preview = 'https://example.org/photo/abc-1.png';

		return [
			'linked preview'          => ["Text\n[url={$full}][img={$preview}]desc[/img][/url]\n#tag", "Text\n\n#tag"],
			'image with url'          => ["[img={$full}]desc[/img] text", ' text'],
			'brackets in description' => ["[img={$full}]a [b] c[/img] text", ' text'],
			'plain image'             => ["[img]{$full}[/img] text", ' text'],
			'sized image'             => ["[img=10x20]{$full}[/img] text", ' text'],
			'other image'             => ['[img]https://example.org/photo/other-0.png[/img] text', '[img]https://example.org/photo/other-0.png[/img] text'],
			'other link'              => ["[url=https://example.org/page][img]https://example.org/photo/other-0.png[/img][/url]", "[url=https://example.org/page][img]https://example.org/photo/other-0.png[/img][/url]"],
			'link to page'            => ["[url=https://example.org/page][img={$preview}]d[/img][/url] text", ' text'],
			'image in share'          => [
				"Comment\n[share author='A' link='https://example.org/p/1']Quoted [url={$full}][img={$preview}]desc[/img][/url] text[/share]",
				"Comment\n[share author='A' link='https://example.org/p/1']Quoted  text[/share]",
			],
			'plain img share' => [
				"Comment\n[share author='A' link='https://example.org/p/1'][img]{$full}[/img] Quoted[/share]",
				"Comment\n[share author='A' link='https://example.org/p/1'] Quoted[/share]",
			],
			'other in share' => [
				"[share author='A' link='https://example.org/p/1'][img]https://example.org/photo/other-0.png[/img][/share]",
				"[share author='A' link='https://example.org/p/1'][img]https://example.org/photo/other-0.png[/img][/share]",
			],
		];
	}

	#[DataProvider('dataRemoveImagesByUrl')]
	public function testRemoveImagesByUrl(string $body, string $expected): void
	{
		$urls = ['https://example.org/photo/abc-0.png', 'https://example.org/photo/abc-1.png'];

		self::assertSame($expected, Media::removeImagesByUrl($urls, $body));
	}

	public static function dataHLSPlaylistDuration(): array
	{
		return [
			'segments'    => ["#EXTM3U\n#EXTINF:10.0,\na.ts\n#EXTINF:9.6,\nb.ts\n#EXT-X-ENDLIST\n", 20],
			'live stream' => ["#EXTM3U\n#EXTINF:10.0,\na.ts\n", null],
			'no segments' => ["#EXTM3U\n#EXT-X-ENDLIST\n", null],
			'zero length' => ["#EXTM3U\n#EXTINF:0.2,\na.ts\n#EXT-X-ENDLIST\n", null],
			'too long'    => ["#EXTM3U\n#EXTINF:99999999999999999999,\na.ts\n#EXT-X-ENDLIST\n", null],
		];
	}

	#[DataProvider('dataHLSPlaylistDuration')]
	public function testGetHLSPlaylistDuration(string $playlist, ?int $expected): void
	{
		$method = new \ReflectionMethod(Media::class, 'getHLSPlaylistDuration');

		self::assertSame($expected, $method->invoke(null, $playlist));
	}
}
