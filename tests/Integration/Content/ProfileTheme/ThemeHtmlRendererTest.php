<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\ProfileTheme;

use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\ProfileTheme\ThemeHtmlRenderer;
use Friendica\Core\Protocol;
use Friendica\Network\Entity\MimeType;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\Uri;

class ThemeHtmlRendererTest extends FixtureTestCase
{
	public function testHiddenMediaOfQuotedPost(): void
	{
		$photo  = new PostMedia(1, new Uri('https://remote.test/photo.png'), PostMedia::TYPE_IMAGE, new MimeType('image', 'png'), null);
		$quoted = [
			'uri-id'        => 1,
			'uri'           => 'https://remote.test/post/1',
			'guid'          => 'guid-1',
			'plink'         => 'https://remote.test/post/1',
			'network'       => Protocol::ACTIVITYPUB,
			'created'       => '2026-12-28 23:30:00',
			'title'         => '',
			'body'          => 'Quoted text [img]https://remote.test/photo.png[/img]',
			'author-name'   => 'Joe Doe',
			'author-link'   => 'https://remote.test/joe',
			'author-avatar' => '',
			'hidden-media'  => new PostMedias([$photo]),
		];

		$html = $this->dice->create(ThemeHtmlRenderer::class)->renderBody(1, 'Text', $quoted);

		self::assertStringContainsString('Quoted text', $html);
		self::assertStringNotContainsString('photo.png', $html);
	}
}
