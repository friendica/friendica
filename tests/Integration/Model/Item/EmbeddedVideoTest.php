<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Item;

use Friendica\Domain\Post\Collection\PostMedias;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Base\Network\Entity\MimeType;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\Uri;
use ReflectionMethod;

/**
 * Videos of video platforms (e.g. YouTube) are shown like video posts: title, player, body
 */
class EmbeddedVideoTest extends FixtureTestCase
{
	private const UID     = 1042;
	private const URI_ID  = 20007;
	private const CONTENT = '<p>Description of the video</p>';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	private function getVideo(): PostMedia
	{
		return new PostMedia(
			uriId: self::URI_ID,
			url: new Uri('https://www.youtube.com/watch?v=abc'),
			type: PostMedia::TYPE_HTML,
			mimetype: new MimeType('text', 'html'),
			activityUriId: null,
			description: 'Other text',
			name: 'Video',
			playerUrl: new Uri('https://www.youtube.com/embed/abc'),
			playerWidth: 480,
			playerHeight: 270,
			embedType: 'video',
			pageType: 'video.other',
		);
	}

	private function render(int $postType, int $uid): string
	{
		$attachments = ['visual' => new PostMedias(), 'link' => new PostMedias([$this->getVideo()]), 'card' => []];

		return (new ReflectionMethod(Item::class, 'addLinkAttachment'))->invoke(null, self::URI_ID, $attachments, 'Description of the video', self::CONTENT, false, [], $uid, ['post-type' => $postType]);
	}

	public function testPlayerIsPlacedBeforeTheBodyOfVideoPages(): void
	{
		$content = $this->render(Item::PT_DOCUMENT, self::UID);

		self::assertStringStartsWith('<div class="body-attach">', $content);
		self::assertStringContainsString('https://www.youtube.com/embed/abc', $content);
		self::assertStringEndsWith(self::CONTENT, $content);
	}

	public function testLinkCardIsPlacedAfterTheBodyOfOtherPosts(): void
	{
		$content = $this->render(Item::PT_ARTICLE, self::UID);

		self::assertStringStartsWith(self::CONTENT, $content);
	}

	public function testPlayerIsntPlacedBeforeTheBodyWithoutConsent(): void
	{
		DI::pConfig()->set(self::UID, 'system', 'embed_external_media', false);

		$content = $this->render(Item::PT_DOCUMENT, self::UID);

		self::assertStringStartsWith(self::CONTENT, $content);
		self::assertStringNotContainsString('<iframe', $content);
	}

	public function testPlayerIsntPlacedBeforeTheBodyForVisitors(): void
	{
		$content = $this->render(Item::PT_DOCUMENT, 0);

		self::assertStringStartsWith(self::CONTENT, $content);
	}
}
