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
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Network\Entity\MimeType;
use Friendica\Protocol\Activity;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\Uri;

class ThemeHtmlRendererTest extends FixtureTestCase
{
	private const URI_ID = 20001;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	private function renderQuote(string $body): string
	{
		$photo  = new PostMedia(self::URI_ID, new Uri('https://remote.test/photo.png'), PostMedia::TYPE_IMAGE, new MimeType('image', 'png'), null);
		$quoted = [
			'uri-id'        => self::URI_ID,
			'uri'           => 'https://remote.test/post/1',
			'guid'          => 'guid-1',
			'plink'         => 'https://remote.test/post/1',
			'network'       => Protocol::ACTIVITYPUB,
			'created'       => '2026-12-28 23:30:00',
			'title'         => '',
			'body'          => $body,
			'author-name'   => 'Joe Doe',
			'author-link'   => 'https://remote.test/joe',
			'author-avatar' => '',
			'hidden-media'  => new PostMedias([$photo]),
		];

		return $this->dice->create(ThemeHtmlRenderer::class)->renderBody(self::URI_ID, 'Text', $quoted);
	}

	public function testHiddenMediaOfQuotedPost(): void
	{
		$html = $this->renderQuote('Quoted text [img]https://remote.test/photo.png[/img]');

		self::assertStringContainsString('Quoted text', $html);
		self::assertStringNotContainsString('photo.png', $html);
	}

	public function testVisibleMediaOfQuotedPostIsKept(): void
	{
		foreach (['https://remote.test/photo.png', 'https://friendica.local/visible.png'] as $url) {
			DI::dba()->insert('post-media', ['uri-id' => self::URI_ID, 'url' => $url, 'type' => PostMedia::TYPE_IMAGE, 'mimetype' => 'image/png']);
		}

		$html = $this->renderQuote('Quoted text');

		self::assertStringContainsString('visible.png', $html);
		self::assertStringNotContainsString('photo.png', $html);
	}

	public function testAuthorOfNotesIsEscaped(): void
	{
		$note = ['uri-id' => self::URI_ID, 'verb' => Activity::ANNOUNCE, 'body' => '', 'author-id' => 7, 'author-name' => 'Joe <b>', 'author-link' => 'https://remote.test/joe'];

		$html = $this->dice->create(ThemeHtmlRenderer::class)->renderNotes([$note], new \DateTimeZone('UTC'));

		self::assertStringContainsString('<a href="https://remote.test/joe">Joe &lt;b&gt;</a> reshared this.', $html);
	}
}
