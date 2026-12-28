<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Post\Entity;

use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Network\Entity\MimeType;
use Friendica\Post\MediaUrlHash;
use Friendica\Util\Proxy;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\TestCase;

final class PostMediaTest extends TestCase
{
	private const ID           = 42;
	private const RESOURCE_URL = 'https://remote.example/image.jpg';

	private static function postMedia(): PostMedia
	{
		return new PostMedia(23, new Uri(self::RESOURCE_URL), PostMedia::TYPE_IMAGE, new MimeType('image', 'jpeg'), null, id: self::ID);
	}

	private static function assertHashFits(string $path): void
	{
		parse_str((string) parse_url($path, PHP_URL_QUERY), $query);

		self::assertTrue(MediaUrlHash::isValid(self::RESOURCE_URL, (string) $query[MediaUrlHash::QUERY_PARAMETER]));
	}

	public function testPhotoPathCarriesTheHashOfTheResource(): void
	{
		$path = self::postMedia()->getPhotoPath(Proxy::SIZE_SMALL);

		self::assertStringStartsWith('/photo/media/' . Proxy::PIXEL_SMALL . '/' . self::ID . '?', $path);
		self::assertHashFits($path);
	}

	public function testPreviewPathCarriesTheHashOfTheResource(): void
	{
		$path = self::postMedia()->getPreviewPath();

		self::assertStringStartsWith('/photo/preview/' . self::ID . '?', $path);
		self::assertHashFits($path);
	}

	public function testBlurredPreviewPathKeepsTheBlurParameter(): void
	{
		$path = self::postMedia()->getPreviewPath(Proxy::SIZE_MEDIUM, true);

		self::assertStringStartsWith('/photo/preview/' . Proxy::PIXEL_MEDIUM . '/' . self::ID . '?blur=1&', $path);
		self::assertHashFits($path);
	}

	public function testBlockedPlayerIsNotEmbeddable(): void
	{
		$url      = new Uri('https://remote.example/video');
		$mimetype = new MimeType('text', 'html');
		$player   = new Uri('https://remote.example/player');

		$allowed = new PostMedia(23, $url, PostMedia::TYPE_HTML, $mimetype, null, playerUrl: $player, playerHeight: 270, embedHtml: '<iframe></iframe>');
		$blocked = new PostMedia(23, $url, PostMedia::TYPE_HTML, $mimetype, null, playerUrl: $player, playerHeight: 270, embedHtml: '<iframe></iframe>', playerBlocked: true);

		self::assertTrue($allowed->isEmbeddable());
		self::assertFalse($blocked->isEmbeddable());
		self::assertFalse($blocked->withUrl(new Uri('https://remote.example/other'))->isEmbeddable());
		self::assertSame($player, $blocked->playerUrl);
	}
}
