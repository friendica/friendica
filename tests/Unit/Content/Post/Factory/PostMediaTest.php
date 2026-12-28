<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Post\Factory;

use Friendica\Content\Post\Entity\PostMedia as PostMediaEntity;
use Friendica\Content\Post\Factory\PostMedia;
use Friendica\Event\BlockPlayerEvent;
use Friendica\Network\Factory\MimeType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;

final class PostMediaTest extends TestCase
{
	/**
	 * @param bool|null $blocked Value that is set by an addon, null when no addon is involved
	 */
	private function createMedia(?string $playerUrl, ?string $embedHtml, ?bool $blocked = null): PostMediaEntity
	{
		$eventDispatcher = $this->createStub(EventDispatcherInterface::class);
		$eventDispatcher->method('dispatch')->willReturnCallback(function (BlockPlayerEvent $event) use ($blocked): BlockPlayerEvent {
			$event->setBlocked($blocked ?? $event->isBlocked());
			return $event;
		});

		$factory = new PostMedia(new MimeType(new NullLogger()), $eventDispatcher, new NullLogger());

		return $factory->createFromTableRow([
			'url'             => 'https://remote.example/video',
			'type'            => PostMediaEntity::TYPE_HTML,
			'player-url'      => $playerUrl,
			'player-height'   => 270,
			'embed-html'      => $embedHtml,
			'id'              => 0,
			'uri-id'          => 1,
			'mimetype'        => null,
			'media-uri-id'    => null,
			'width'           => null,
			'height'          => null,
			'size'            => null,
			'preview'         => null,
			'preview-width'   => null,
			'preview-height'  => null,
			'description'     => null,
			'name'            => null,
			'author-url'      => null,
			'author-name'     => null,
			'author-image'    => null,
			'publisher-url'   => null,
			'publisher-name'  => null,
			'publisher-image' => null,
			'blurhash'        => null,
			'player-width'    => null,
			'embed-type'      => null,
			'embed-width'     => null,
			'embed-height'    => null,
			'page-type'       => null,
			'schematypes'     => null,
			'attach-id'       => null,
			'language'        => null,
			'published'       => null,
			'modified'        => null,
		]);
	}

	public static function dataEmbeddable(): array
	{
		return [
			'Vimeo'                      => ['https://player.vimeo.com/video/123?h=abc', true],
			'Dailymotion'                => ['https://geo.dailymotion.com/player.html?video=x123&', false],
			'Dailymotion legacy'         => ['https://www.dailymotion.com/embed/video/x123', false],
			'Dailymotion with player ID' => ['https://geo.dailymotion.com/player/xabc.html?video=x123', true],
		];
	}

	#[DataProvider('dataEmbeddable')]
	public function testBlockedPlayers(string $player, bool $expected): void
	{
		self::assertSame($expected, $this->createMedia($player, null)->isEmbeddable());
		self::assertSame($expected, $this->createMedia(null, '<iframe src="' . $player . '"></iframe>')->isEmbeddable());
	}

	public function testAddonCanBlockAndAllowPlayers(): void
	{
		self::assertFalse($this->createMedia('https://player.vimeo.com/video/123', null, true)->isEmbeddable());
		self::assertTrue($this->createMedia('https://geo.dailymotion.com/player.html?video=x123', null, false)->isEmbeddable());
	}
}
