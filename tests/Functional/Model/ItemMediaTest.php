<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ItemMediaTest extends FixtureTestCase
{
	private const VIEWER         = 1042;
	private const URI_ID         = 20003;
	private const QUOTING_URI_ID = 20001;
	private const AUTHOR_ID      = 3043;
	private const FILE           = 'https://remote.example/attach/1';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DBA::update('contact', ['url' => 'https://remote.example/profile/other'], ['id' => self::AUTHOR_ID]);
	}

	public static function playerProvider(): array
	{
		return [
			'restricted video'           => [true],
			'restricted audio'           => [true, ['type' => PostMedia::TYPE_AUDIO]],
			'restricted video, video.js' => [true, [], [], self::VIEWER, true],
			'public'                     => [false, [], ['private' => Item::PUBLIC]],
			'unlisted'                   => [false, [], ['private' => Item::UNLISTED]],
			'anonymous viewer'           => [false, [], [], 0],
			'author on another system'   => [false, [], ['network' => Protocol::ACTIVITYPUB]],
			'file on another server'     => [false, ['url' => 'https://cdn.example/video.mp4']],
			'file on this server'        => [false, ['url' => 'https://friendica.local/attach/1']],
		];
	}

	/**
	 * The server of the author denies restricted files to the browser, see issue 16488.
	 */
	#[DataProvider('playerProvider')]
	public function testPlayerSource(bool $streamed, array $media = [], array $post = [], int $viewer = self::VIEWER, bool $videoJs = false): void
	{
		$media += ['uri-id' => self::URI_ID, 'type' => PostMedia::TYPE_VIDEO, 'url' => self::FILE, 'mimetype' => 'video/mp4', 'width' => 320, 'height' => 240];
		$post += ['private' => Item::PRIVATE, 'network' => Protocol::DFRN];

		DBA::insert('post-media', $media);
		$id = DBA::lastInsertId();
		DBA::update('post-user', ['private' => $post['private']], ['uri-id' => self::URI_ID, 'uid' => self::VIEWER]);
		DBA::update('contact', ['network' => $post['network']], ['id' => self::AUTHOR_ID]);
		DI::config()->set('system', 'videojs', $videoJs);
		DI::config()->set('system', 'display_remote_media', true);
		if ($viewer !== 0) {
			DI::userSession()->set('authenticated', true);
			DI::userSession()->set('uid', $viewer);
		}

		$item = Post::selectFirst([], ['uri-id' => self::URI_ID, 'uid' => self::VIEWER]);
		$html = Item::prepareBody($item, true);

		self::assertMatchesRegularExpression('#<(video|audio) #', $html);
		if ($streamed) {
			self::assertStringContainsString('src="' . DI::baseUrl() . '/media/stream/' . $id . '"', $html);
			self::assertStringNotContainsString('src="' . $media['url'], $html);
			// Every preloaded file would keep a process of this server busy
			self::assertStringContainsString('preload="none"', $html);
		} else {
			self::assertStringContainsString('src="' . $media['url'] . '"', $html);
			self::assertStringNotContainsString('/media/stream/', $html);
		}
	}

	public static function embeddedProvider(): array
	{
		return [
			'video'                   => ['video', ['type' => PostMedia::TYPE_VIDEO, 'width' => 320, 'height' => 240]],
			'video without dimension' => ['video', ['type' => PostMedia::TYPE_VIDEO, 'width' => 0, 'height' => 0]],
			'audio'                   => ['audio', ['type' => PostMedia::TYPE_AUDIO]],
		];
	}

	#[DataProvider('embeddedProvider')]
	public function testPlayerInTheTextOfARestrictedPost(string $tag, array $media): void
	{
		DBA::insert('post-media', $media + ['uri-id' => self::URI_ID, 'url' => self::FILE]);
		$id = DBA::lastInsertId();
		DBA::update('post-content', ['body' => 'Text [' . $tag . ']' . self::FILE . '[/' . $tag . '] more text'], ['uri-id' => self::URI_ID]);
		DBA::update('post-user', ['private' => Item::PRIVATE], ['uri-id' => self::URI_ID, 'uid' => self::VIEWER]);
		DBA::update('contact', ['network' => Protocol::DFRN], ['id' => self::AUTHOR_ID]);
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::VIEWER);

		$item = Post::selectFirst([], ['uri-id' => self::URI_ID, 'uid' => self::VIEWER]);
		$html = Item::prepareBody($item, true);

		self::assertStringContainsString('src="' . DI::baseUrl() . '/media/stream/' . $id . '"', $html);
		self::assertStringNotContainsString('src="' . self::FILE, $html);
	}

	public function testPlayerInAQuotedRestrictedPost(): void
	{
		DBA::insert('post-media', ['uri-id' => self::URI_ID, 'type' => PostMedia::TYPE_VIDEO, 'url' => self::FILE, 'width' => 320, 'height' => 240]);
		$id = DBA::lastInsertId();
		// Restricted posts have no public copy
		DBA::delete('post-user', ['uri-id' => self::URI_ID, 'uid' => 0]);
		DBA::update('post-user', ['private' => Item::PRIVATE], ['uri-id' => self::URI_ID, 'uid' => self::VIEWER]);
		DBA::update('contact', ['network' => Protocol::DFRN], ['id' => self::AUTHOR_ID]);
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::VIEWER);

		$item = Post::selectFirst([], ['uri-id' => self::QUOTING_URI_ID, 'uid' => self::VIEWER]);

		$item['quote-uri-id'] = self::URI_ID;

		$html = Item::prepareBody($item, true);

		self::assertStringContainsString('src="' . DI::baseUrl() . '/media/stream/' . $id . '"', $html);
		self::assertStringNotContainsString('src="' . self::FILE, $html);
	}
}
