<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\TumblrHtmlRenderer;
use Friendica\Content\ProfileTheme\ValueObject\Photo;
use Friendica\Core\Renderer;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;

class TumblrHtmlRendererTest extends FixtureTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	public function testPhotoset(): void
	{
		$html = (new TumblrHtmlRenderer())->renderPhotoset([new Photo('https://remote.test/a.png?x=1&y=2', 0, 0, 'A "tree"'), new Photo('/b.png', 0, 0, '')]);

		self::assertStringContainsString('<div class="html_photoset"><img src="https://remote.test/a.png?x=1&amp;y=2" alt="A &quot;tree&quot;"', $html);
		self::assertSame(2, substr_count($html, '<img '));
	}

	public function testButton(): void
	{
		$html = (new TumblrHtmlRenderer())->renderButton('like_button', '♡', 'https://friendica.local/display/1', 'Like "it"');

		self::assertStringContainsString('<a class="like_button" href="https://friendica.local/display/1" title="Like &quot;it&quot;" aria-label="Like &quot;it&quot;">♡</a>', $html);
	}
}
