<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\App\BaseURL;
use Friendica\Content\Item as ContentItem;
use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\Post\PollRenderer;
use Friendica\Content\ProfileTheme\ThemeHtmlRenderer;
use Friendica\Core\L10n;
use Friendica\Network\Entity\MimeType;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\TestCase;

class ThemeHtmlRendererTest extends TestCase
{
	private static function media(int $type, string $name): PostMedia
	{
		return new PostMedia(1, new Uri('https://remote.test/' . $name), $type, new MimeType('image', 'png'), null);
	}

	public function testHiddenMediaIsRemovedFromBody(): void
	{
		$pollRenderer = (new \ReflectionClass(PollRenderer::class))->newInstanceWithoutConstructor();
		$renderer     = new ThemeHtmlRenderer(self::createStub(ContentItem::class), $pollRenderer, self::createStub(BaseURL::class), self::createStub(L10n::class));

		$body = 'A[img]https://remote.test/photo.png[/img] B[video]https://remote.test/video.mp4[/video] C[audio]https://remote.test/audio.ogg[/audio] D[img]https://remote.test/other.png[/img] E';

		self::assertSame($body, $renderer->cleanBody($body, new PostMedias()));
		self::assertSame(
			'A B C D[img]https://remote.test/other.png[/img] E',
			$renderer->cleanBody($body, new PostMedias([
				self::media(PostMedia::TYPE_IMAGE, 'photo.png'),
				self::media(PostMedia::TYPE_VIDEO, 'video.mp4'),
				self::media(PostMedia::TYPE_AUDIO, 'audio.ogg'),
			])),
		);
	}
}
