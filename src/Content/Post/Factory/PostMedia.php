<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Content\Post\Factory;

use Friendica\BaseFactory;
use Friendica\Capabilities\ICanCreateFromTableRow;
use Friendica\Content\Post\Entity\PostMedia as PostMediaEntity;
use Friendica\Event\BlockPlayerEvent;
use Friendica\Model\Post;
use Friendica\Network\Entity\MimeType as MimeTypeEntity;
use Friendica\Network\Factory\MimeType as MimeTypeFactory;
use Friendica\Util\Images;
use Friendica\Util\Network as UtilNetwork;
use GuzzleHttp\Psr7\Uri;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use stdClass;

class PostMedia extends BaseFactory implements ICanCreateFromTableRow
{
	public function __construct(
		private readonly MimeTypeFactory $mimeTypeFactory,
		private readonly EventDispatcherInterface $eventDispatcher,
		LoggerInterface $logger,
	) {
		parent::__construct($logger);
	}

	/**
	 * @inheritDoc
	 */
	public function createFromTableRow(array $row): PostMediaEntity
	{
		return new PostMediaEntity(
			$row['uri-id'],
			UtilNetwork::createUriFromString($row['url']),
			$row['type'],
			$this->mimeTypeFactory->createFromContentType($row['mimetype']),
			$row['media-uri-id'],
			$row['width'],
			$row['height'],
			$row['size'],
			UtilNetwork::createUriFromString($row['preview']),
			$row['preview-width'],
			$row['preview-height'],
			$row['description'],
			$row['name'],
			UtilNetwork::createUriFromString($row['author-url']),
			$row['author-name'],
			UtilNetwork::createUriFromString($row['author-image']),
			UtilNetwork::createUriFromString($row['publisher-url']),
			$row['publisher-name'],
			UtilNetwork::createUriFromString($row['publisher-image']),
			$row['blurhash'],
			UtilNetwork::createUriFromString($row['player-url']),
			$row['player-width'],
			$row['player-height'],
			$row['id'],
			$row['attach-id'],
			$row['language'],
			$row['published'],
			$row['modified'],
			$row['embed-type'],
			$row['embed-html'],
			$row['embed-width'],
			$row['embed-height'],
			$row['page-type'],
			$row['schematypes'] ? json_decode((string) $row['schematypes'], true) : null,
			$this->isBlockedPlayer((string) $row['url'], (string) $row['player-url'], (string) $row['embed-html']),
		);
	}

	/**
	 * Checks for players that are provided via oEmbed but can't be used on other sites
	 *
	 * All rules for blocked players belong here.
	 *
	 * @param string $url       URL of the media
	 * @param string $playerUrl URL of the player, empty when there is none
	 * @param string $embedHtml HTML of the player, empty when there is none
	 * @return bool
	 */
	private function isBlockedPlayer(string $url, string $playerUrl, string $embedHtml): bool
	{
		if ($playerUrl === '' && $embedHtml === '') {
			return false;
		}

		// Dailymotion only allows embedding with the player ID of a customer
		// @see https://developers.dailymotion.com/reference/migration-guide-new-embed-endpoint
		$blocked = preg_match('~//(geo\.dailymotion\.com/player\.html|(www\.)?dailymotion\.com/embed/)~', $playerUrl . ' ' . $embedHtml) === 1;

		return $this->eventDispatcher->dispatch(new BlockPlayerEvent($url, $playerUrl, $embedHtml, $blocked))->isBlocked();
	}

	/**
	 * Create a PostMedia entity from an image element
	 *
	 * @param integer $uriId
	 * @param stdClass $image
	 * @return PostMediaEntity
	 */
	public function createFromATProtocolImageEmbed(int $uriId, stdClass $image): PostMediaEntity
	{
		return new PostMediaEntity(
			$uriId,
			new Uri($image->fullsize),
			PostMediaEntity::TYPE_IMAGE,
			new MimeTypeEntity('unkn', 'unkn'),
			null,
			null,
			null,
			null,
			new Uri($image->thumb),
			null,
			null,
			$image->alt,
		);
	}

	/**
	 * Create a PostMedia entity from an external embed element
	 *
	 * @param integer $uriId
	 * @param stdClass $external
	 * @return PostMediaEntity
	 */
	public function createFromATProtocolExternalEmbed(int $uriId, stdClass $external): PostMediaEntity
	{
		return new PostMediaEntity(
			$uriId,
			new Uri($external->uri),
			PostMediaEntity::TYPE_HTML,
			new MimeTypeEntity('text', 'html'),
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			$external->description,
			$external->title,
		);
	}

	/**
	 * Create a PostMedia entity from an attachment array
	 *
	 * @param array $attachment
	 * @param integer $uriId
	 * @param integer $id
	 * @return PostMediaEntity
	 */
	public function createFromAttachment(array $attachment, int $uriId = 0, int $id = 0)
	{
		$row = [
			'id'              => $id,
			'uri-id'          => $uriId,
			'url'             => $attachment['url'],
			'type'            => PostMediaEntity::TYPE_HTML,
			'mimetype'        => null,
			'media-uri-id'    => null,
			'width'           => null,
			'height'          => null,
			'size'            => null,
			'preview'         => $attachment['image'] ?? $attachment['preview'] ?? null,
			'preview-width'   => null,
			'preview-height'  => null,
			'description'     => $attachment['description'] ?? null,
			'name'            => $attachment['title']       ?? null,
			'author-url'      => $attachment['author_url']  ?? null,
			'author-name'     => $attachment['author_name'] ?? null,
			'author-image'    => null,
			'publisher-url'   => $attachment['provider_url']  ?? null,
			'publisher-name'  => $attachment['provider_name'] ?? null,
			'publisher-image' => null,
			'blurhash'        => null,
			'player-url'      => $attachment['player_url']    ?? null,
			'player-width'    => $attachment['player_width']  ?? null,
			'player-height'   => $attachment['player_height'] ?? null,
			'embed-type'      => $attachment['embed_type']    ?? null,
			'embed-html'      => $attachment['embed_html']    ?? null,
			'embed-width'     => $attachment['embed_width']   ?? null,
			'embed-height'    => $attachment['embed_height']  ?? null,
			'page-type'       => $attachment['page_type']     ?? null,
			'schematypes'     => null,
			'attach-id'       => null,
			'language'        => null,
			'published'       => null,
			'modified'        => null,
		];

		if (isset($row['preview'])) {
			$imagedata = Images::getInfoFromURLCached($row['preview']);
			if ($imagedata) {
				$row['preview-width']  = $imagedata[0];
				$row['preview-height'] = $imagedata[1];
				$row['blurhash']       = $imagedata['blurhash'] ?? null;
			}
		}

		return $this->createFromTableRow($row);
	}

	/**
	 * Create a link entity for the page of a video. It intentionally doesn't contain the player of the video.
	 *
	 * @param PostMediaEntity $video
	 * @param string          $url        URL of the video page
	 * @param string          $name       Title of the video
	 * @param string          $authorName
	 * @param string          $authorUrl
	 * @return PostMediaEntity
	 */
	public function createLinkFromVideo(PostMediaEntity $video, string $url, string $name, string $authorName, string $authorUrl): PostMediaEntity
	{
		return $this->createFromTableRow([
			'id'              => 0,
			'uri-id'          => $video->uriId,
			'url'             => $url,
			'type'            => PostMediaEntity::TYPE_HTML,
			'mimetype'        => null,
			'media-uri-id'    => null,
			'width'           => null,
			'height'          => null,
			'size'            => null,
			'preview'         => $video->preview ? (string) $video->preview : null,
			'preview-width'   => $video->previewWidth,
			'preview-height'  => $video->previewHeight,
			'description'     => null,
			'name'            => $name ?: null,
			'author-url'      => $authorUrl ?: null,
			'author-name'     => $authorName ?: null,
			'author-image'    => null,
			'publisher-url'   => null,
			'publisher-name'  => null,
			'publisher-image' => null,
			'blurhash'        => $video->blurhash,
			'player-url'      => null,
			'player-width'    => null,
			'player-height'   => null,
			'embed-type'      => null,
			'embed-html'      => null,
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

	/**
	 * Create a PostMedia entity from parsed URL data
	 *
	 * @param array $data
	 * @param integer $uriId
	 * @param integer $id
	 * @return PostMediaEntity
	 */
	public function createFromParseUrl(array $data, int $uriId = 0, int $id = 0)
	{
		$row = [
			'id'              => $id,
			'uri-id'          => $uriId,
			'url'             => $data['url'],
			'type'            => Post\Media::getType($data['mimetype'] ?? ''),
			'mimetype'        => $data['mimetype'] ?? null,
			'media-uri-id'    => null,
			'width'           => null,
			'height'          => null,
			'size'            => $data['size']                  ?? null,
			'preview'         => $data['images'][0]['src']      ?? null,
			'preview-width'   => $data['images'][0]['width']    ?? null,
			'preview-height'  => $data['images'][0]['height']   ?? null,
			'description'     => $data['text']                  ?? null,
			'name'            => $data['title']                 ?? null,
			'author-url'      => $data['author_url']            ?? null,
			'author-name'     => $data['author_name']           ?? null,
			'author-image'    => $data['author_img']            ?? null,
			'publisher-url'   => $data['publisher_url']         ?? null,
			'publisher-name'  => $data['publisher_name']        ?? null,
			'publisher-image' => $data['publisher_img']         ?? null,
			'blurhash'        => $data['images'][0]['blurhash'] ?? null,
			'player-url'      => $data['player']['embed']       ?? null,
			'player-width'    => $data['player']['width']       ?? null,
			'player-height'   => $data['player']['height']      ?? null,
			'embed-type'      => $data['embed']['type']         ?? null,
			'embed-html'      => $data['embed']['html']         ?? null,
			'embed-width'     => $data['embed']['width']        ?? null,
			'embed-height'    => $data['embed']['height']       ?? null,
			'page-type'       => $data['pagetype']              ?? null,
			'attach-id'       => null,
			'language'        => $data['language']  ?? null,
			'published'       => $data['published'] ?? null,
			'modified'        => $data['modified']  ?? null,
			'schematypes'     => isset($data['schematypes']) ? json_encode($data['schematypes']) : null,
		];

		return $this->createFromTableRow($row);
	}
}
