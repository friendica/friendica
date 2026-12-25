<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module;

use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\DI;
use Friendica\Delivery\Api\Factory\Twitter\Media as TwitterMedia;
use Friendica\Delivery\Module\Photo;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\Post\MediaUrlHash;
use Friendica\Test\ApiTestCase;
use Friendica\Base\Util\Proxy;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Friendica\Domain\Post\Link;
use Friendica\Domain\Post\Media;

/** By-id photo URLs only work with the hash of the proxied resource URL. */
class PhotoByIdTest extends ApiTestCase
{
	private const URI_ID       = 20001; // 'https://friendica.local/objects/1' from api.fixture.php
	private const RESOURCE_URL = 'https://remote.example/image.jpg';
	private const OTHER_URL    = 'https://remote.example/other.jpg';

	private int $mediaId;
	private int $linkId;

	protected function setUp(): void
	{
		parent::setUp();

		self::assertTrue(DI::dba()->insert('post-media', ['uri-id' => self::URI_ID, 'url' => self::RESOURCE_URL, 'type' => PostMedia::TYPE_IMAGE, 'mimetype' => 'image/jpeg']));
		$this->mediaId = (int) DI::dba()->lastInsertId();

		self::assertTrue(DI::dba()->insert('post-link', ['uri-id' => self::URI_ID, 'url' => self::RESOURCE_URL, 'mimetype' => 'image/jpeg']));
		$this->linkId = (int) DI::dba()->lastInsertId();
	}

	private static function hashOf(string $url): string
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		return (string) ($query[MediaUrlHash::QUERY_PARAMETER] ?? '');
	}

	/** @return array<string, array{string, ?string}> */
	public static function deniedRequests(): array
	{
		$otherHash = self::hashOf(MediaUrlHash::append('', self::OTHER_URL));

		$cases = [];
		foreach (['media', 'preview', 'link'] as $type) {
			$cases[$type . ' without hash']        = [$type, null];
			$cases[$type . ' with wrong hash']     = [$type, str_repeat('0', 32)];
			$cases[$type . ' with other url hash'] = [$type, $otherHash];
		}

		return $cases;
	}

	#[DataProvider('deniedRequests')]
	public function testRequestWithoutMatchingHashIsNotFound(string $type, ?string $hash): void
	{
		$id     = $type === 'link' ? $this->linkId : $this->mediaId;
		$query  = $hash === null ? [] : [MediaUrlHash::QUERY_PARAMETER => $hash];
		$module = new Photo(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), [], ['type' => $type, 'id' => $id]);

		$this->expectException(NotFoundException::class);
		$module->handleRequest((new ServerRequest('GET', DI::baseUrl() . '/photo/' . $type . '/' . $id))->withQueryParams($query));
	}

	public function testMediaUrlsCarryTheHashOfTheResource(): void
	{
		$url     = Media::getUrlForId($this->mediaId, self::RESOURCE_URL);
		$preview = Media::getPreviewUrlForId($this->mediaId, self::RESOURCE_URL, Proxy::SIZE_MEDIUM);

		self::assertStringStartsWith(DI::baseUrl() . '/photo/media/' . $this->mediaId . '?', $url);
		self::assertStringStartsWith(DI::baseUrl() . '/photo/preview/', $preview);
		self::assertTrue(MediaUrlHash::isValid(self::RESOURCE_URL, self::hashOf($url)));
		self::assertTrue(MediaUrlHash::isValid(self::RESOURCE_URL, self::hashOf($preview)));
	}

	/** @return array<string, array{string, string}> */
	public static function linkSizes(): array
	{
		return [
			'original' => ['', ''],
			'micro'    => [Proxy::SIZE_MICRO, Proxy::PIXEL_MICRO . '/'],
			'thumb'    => [Proxy::SIZE_THUMB, Proxy::PIXEL_THUMB . '/'],
			'small'    => [Proxy::SIZE_SMALL, Proxy::PIXEL_SMALL . '/'],
			'medium'   => [Proxy::SIZE_MEDIUM, Proxy::PIXEL_MEDIUM . '/'],
			'large'    => [Proxy::SIZE_LARGE, Proxy::PIXEL_LARGE . '/'],
		];
	}

	#[DataProvider('linkSizes')]
	public function testLinkUrlCarriesTheHashOfTheStoredUrl(string $size, string $pixels): void
	{
		$url = Link::getByLink(self::URI_ID, self::RESOURCE_URL, $size);

		self::assertStringStartsWith(DI::baseUrl() . '/photo/link/' . $pixels . $this->linkId . '?', $url);
		self::assertTrue(MediaUrlHash::isValid(self::RESOURCE_URL, self::hashOf($url)));
	}

	public function testNewLinkUrlCarriesTheHashOfTheStoredUrl(): void
	{
		$resource = 'https://unknown.invalid/image.jpg';
		$url      = Link::getByLink(self::URI_ID, $resource);

		$link = DI::dba()->selectFirst('post-link', ['id', 'url'], ['uri-id' => self::URI_ID, 'url' => $resource]);
		self::assertIsArray($link);
		self::assertStringStartsWith(DI::baseUrl() . '/photo/link/' . $link['id'] . '?', $url);
		self::assertTrue(MediaUrlHash::isValid($link['url'], self::hashOf($url)));
	}

	public function testApiAttachmentsCarryTheHashOfTheResource(): void
	{
		$video = 'https://remote.example/video.mp4';
		self::assertTrue(DI::dba()->insert('post-media', ['uri-id' => self::URI_ID, 'url' => $video, 'preview' => self::OTHER_URL, 'type' => PostMedia::TYPE_VIDEO, 'mimetype' => 'video/mp4']));
		$videoId = (int) DI::dba()->lastInsertId();

		$attachments = array_map(fn (\Friendica\Delivery\Api\Object\Mastodon\Attachment $attachment): array => $attachment->toArray(), DI::mstdnAttachment()->createFromUriId(self::URI_ID));
		$mastodon    = array_filter($attachments, fn (array $attachment): bool => (int) $attachment['id'] === $this->mediaId);
		self::assertCount(1, $mastodon);
		$attachment = array_values($mastodon)[0];
		self::assertTrue(MediaUrlHash::isValid(self::RESOURCE_URL, self::hashOf($attachment['url'])));
		self::assertTrue(MediaUrlHash::isValid(self::RESOURCE_URL, self::hashOf($attachment['preview_url'])));

		$twitter = $this->dice->create(TwitterMedia::class)->createFromUriId(self::URI_ID, '');
		$urls    = array_column($twitter, 'url');
		self::assertContains(Media::getUrlForId($this->mediaId, self::RESOURCE_URL), $urls);
		self::assertContains(Media::getPreviewUrlForId($videoId, $video), $urls);

		$videoAttachment = array_values(array_filter($attachments, fn (array $attachment): bool => (int) $attachment['id'] === $videoId))[0];
		self::assertTrue(MediaUrlHash::isValid($video, self::hashOf($videoAttachment['preview_url'])));
	}
}
