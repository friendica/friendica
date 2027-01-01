<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Content\Post\Repository;

use DOMDocument;
use DOMXPath;
use Friendica\App\BaseURL;
use Friendica\BaseModule;
use Friendica\BaseRepository;
use Friendica\Content\Item;
use Friendica\Content\Post\Collection\PostMedias as PostMediasCollection;
use Friendica\Content\Post\Entity\FileKind;
use Friendica\Content\Post\Entity\PostMedia as PostMediaEntity;
use Friendica\Content\Post\Factory\PostMedia as PostMediaFactory;
use Friendica\Content\Text\HTML;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Renderer;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Event\BlockPlayerEvent;
use Friendica\Model\Post;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Util\Network;
use Friendica\Util\ParseUrl;
use Friendica\Util\Proxy;
use Friendica\Util\Strings;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Repository for PostMedia entities.
 *
 * Provides persistence and rendering helpers for post media objects
 * (images, audio, video, embeds, etc.).
 *
 * @package Friendica\Content\Post\Repository
 */
class PostMedia extends BaseRepository
{
	protected static $table_name = 'post-media';

	/**
	 * PostMedia repository constructor.
	 */
	public function __construct(
		Database $database,
		LoggerInterface $logger,
		private readonly PostMediaFactory $entityFactory,
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly IManageConfigValues $config,
		private readonly BaseURL $baseURL,
		private readonly L10n $l10n,
		private readonly EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($database, $logger, $entityFactory);
	}

	/** @not-deprecated */
	protected function getFactory(): PostMediaFactory
	{
		return $this->entityFactory;
	}

	/**
	 * Low level select helper used by higher-level selectors.
	 *
	 * Queries the `post-media` table and maps rows to entities. Invalid rows
	 * are logged and skipped.
	 *
	 * @param array $condition DBA-style condition array
	 * @param array $params Optional positional parameters
	 * @return PostMediasCollection Collection of PostMediaEntity objects
	 */
	protected function _select(array $condition, array $params = ['order' => ['id' => 'ASC']]): PostMediasCollection
	{
		$rows = $this->db->selectToArray(static::$table_name, [], $condition, $params);

		$Entities = new PostMediasCollection();
		foreach ($rows as $fields) {
			try {
				$Entities[] = $this->getFactory()->createFromTableRow($fields);
			} catch (\Throwable $e) {
				$this->logger->warning('Invalid media row', ['code' => $e->getCode(), 'message' => $e->getMessage(), 'fields' => $fields]);
			}
		}

		return $Entities;
	}

	/**
	 * Return a single PostMedia entity selected by its id.
	 *
	 * @param int $postMediaId Primary key of the media row
	 * @return PostMediaEntity The entity for the requested id
	 * @throws NotFoundException
	 */
	public function selectById(int $postMediaId): PostMediaEntity
	{
		$fields = $this->_selectFirstRowAsArray(['id' => $postMediaId]);

		return $this->getFactory()->createFromTableRow($fields);
	}

	/**
	 * Select PostMedia collection for the given uri-id and optional types.
	 *
	 * @param int $uriId URI id to select media for
	 * @param array $types Optional list of media types to restrict the result
	 * @return PostMediasCollection Collection of PostMedia entities
	 */
	public function selectByUriId(int $uriId, array $types = []): PostMediasCollection
	{
		$condition = ["`uri-id` = ? AND `type` != ?", $uriId, PostMediaEntity::TYPE_UNKNOWN];

		if (!empty($types)) {
			$condition = DBA::mergeConditions($condition, ['type' => $types]);
		}

		return $this->_select($condition);
	}

	/**
	 * Select the PostMedia entities of several posts, grouped by the uri-id of the post.
	 *
	 * @param int[] $uriIds URI ids to select media for
	 * @param array $types  Optional list of media types to restrict the result
	 * @return array<int, PostMediaEntity[]> Media entities keyed by the uri-id, posts without media are missing
	 */
	public function selectByUriIds(array $uriIds, array $types = []): array
	{
		if (empty($uriIds)) {
			return [];
		}

		$condition = DBA::mergeConditions(['uri-id' => array_values($uriIds)], ["`type` != ?", PostMediaEntity::TYPE_UNKNOWN]);

		if (!empty($types)) {
			$condition = DBA::mergeConditions($condition, ['type' => $types]);
		}

		$media = [];
		foreach ($this->_select($condition, ['order' => ['id']]) as $postMedia) {
			$media[$postMedia->uriId][] = $postMedia;
		}

		return $media;
	}

	/**
	 * Select the duration of the given media. The duration isn't part of the media entity.
	 *
	 * @param int[] $postMediaIds Primary keys of the media rows
	 * @return int[] Duration in seconds keyed by the id of the media, media without a known duration are missing
	 */
	public function selectDurations(array $postMediaIds): array
	{
		if (empty($postMediaIds)) {
			return [];
		}

		$durations = [];
		foreach ($this->db->selectToArray(static::$table_name, ['id', 'duration'], DBA::mergeConditions(['id' => array_values($postMediaIds)], ["`duration` > ?", 0])) as $row) {
			$durations[(int) $row['id']] = (int) $row['duration'];
		}

		return $durations;
	}

	/**
	 * Select a single PostMedia entity for the given uri-id and media URL.
	 *
	 * @param int $uriId URI id to search within
	 * @param string $url Full media URL to match
	 * @param array $types Optional list of media types to restrict the search
	 * @return PostMediaEntity|null Matching media entity or null when not found
	 */
	public function selectByURL(int $uriId, string $url, array $types = []): ?PostMediaEntity
	{
		$condition = ["`uri-id` = ? AND `url` = ? AND `type` != ?", $uriId, $url, PostMediaEntity::TYPE_UNKNOWN];

		if (!empty($types)) {
			$condition = DBA::mergeConditions($condition, ['type' => $types]);
		}

		$medias = $this->_select($condition);
		return $medias[0] ?? null;
	}

	/**
	 * Map a PostMedia entity to an array of storage fields.
	 *
	 * The returned array is suitable for insert/update operations on the
	 * `post-media` table. When $includeId is true the `id` field is included.
	 *
	 * @param PostMediaEntity $PostMedia Entity to map
	 * @param bool $includeId Include the `id` field when true
	 * @return array Associative array of storage fields
	 */
	public function getFields(PostMediaEntity $PostMedia, bool $includeId = false): array
	{
		$fields = [
			'uri-id'          => $PostMedia->uriId,
			'url'             => $PostMedia->url->__toString(),
			'type'            => $PostMedia->type,
			'mimetype'        => $PostMedia->mimetype->__toString(),
			'height'          => $PostMedia->height,
			'width'           => $PostMedia->width,
			'size'            => $PostMedia->size,
			'preview'         => $PostMedia->preview ? $PostMedia->preview->__toString() : null,
			'preview-height'  => $PostMedia->previewHeight,
			'preview-width'   => $PostMedia->previewWidth,
			'description'     => $PostMedia->description,
			'name'            => $PostMedia->name,
			'author-url'      => $PostMedia->authorUrl ? $PostMedia->authorUrl->__toString() : null,
			'author-name'     => $PostMedia->authorName,
			'author-image'    => $PostMedia->authorImage ? $PostMedia->authorImage->__toString() : null,
			'publisher-url'   => $PostMedia->publisherUrl ? $PostMedia->publisherUrl->__toString() : null,
			'publisher-name'  => $PostMedia->publisherName,
			'publisher-image' => $PostMedia->publisherImage ? $PostMedia->publisherImage->__toString() : null,
			'media-uri-id'    => $PostMedia->activityUriId,
			'blurhash'        => $PostMedia->blurhash,
			'player-url'      => $PostMedia->playerUrl,
			'player-height'   => $PostMedia->playerHeight,
			'player-width'    => $PostMedia->playerWidth,
			'embed-type'      => $PostMedia->embedType,
			'embed-html'      => $PostMedia->embedHtml,
			'embed-height'    => $PostMedia->embedHeight,
			'embed-width'     => $PostMedia->embedWidth,
			'page-type'       => $PostMedia->pageType,
			'schematypes'     => $PostMedia->schemaTypes ? json_encode($PostMedia->schemaTypes) : null,
			'attach-id'       => $PostMedia->attachId,
			'language'        => $PostMedia->language,
			'published'       => $PostMedia->published,
			'modified'        => $PostMedia->modified,
		];

		if ($includeId) {
			$fields['id'] = $PostMedia->id;
		}
		return $fields;
	}

	/**
	 * Save a PostMedia entity to the database.
	 *
	 * Updates when an id is present, otherwise inserts and returns the
	 * persisted entity.
	 *
	 * @param PostMediaEntity $PostMedia Entity to persist
	 * @return PostMediaEntity Persisted entity
	 */
	public function save(PostMediaEntity $PostMedia): PostMediaEntity
	{
		$fields = $this->getFields($PostMedia);

		if ($PostMedia->id) {
			$this->db->update(self::$table_name, $fields, ['id' => $PostMedia->id]);
		} else {
			$this->db->insert(self::$table_name, $fields, Database::INSERT_IGNORE);

			$newPostMediaId = $this->db->lastInsertId();

			$PostMedia = $this->selectById($newPostMediaId);
		}

		return $PostMedia;
	}


	/**
	 * Split the attachment media into four segments: `visual`, `link`, `additional`, 'hidden'.
	 *
	 * @param int $uri_id URI id the attachments belong to
	 * @param array $links List of link URLs that should be ignored
	 * @param bool $has_media Whether the item has media at all
	 * @param bool $local_visitor Whether the viewer is local (affects remote-media handling)
	 * @return PostMediasCollection[] Associative array with keys `visual`, `link`, `additional`, 'hidden'
	 */
	public function splitAttachments(int $uri_id, array $links = [], bool $has_media = true, bool $local_visitor = true): array
	{
		return $this->splitMedia($has_media ? $this->selectByUriId($uri_id) : new PostMediasCollection(), $links, $local_visitor);
	}

	/**
	 * Split the already loaded media of a post, see splitAttachments()
	 *
	 * @param PostMediasCollection $PostMedias All media of the post
	 * @param array $links List of link URLs that should be ignored
	 * @param bool $local_visitor Whether the viewer is local (affects remote-media handling)
	 * @return PostMediasCollection[] Associative array with keys `visual`, `link`, `additional`, 'hidden'
	 */
	public function splitMedia(PostMediasCollection $PostMedias, array $links = [], bool $local_visitor = true): array
	{
		$attachments = [
			'visual'     => new PostMediasCollection(),
			'link'       => new PostMediasCollection(),
			'additional' => new PostMediasCollection(),
			'hidden'     => new PostMediasCollection(),
		];

		if (!count($PostMedias)) {
			return $attachments;
		}

		$heights    = [];
		$selected   = '';
		$previews   = [];
		$video      = [];
		$is_hls     = false;
		$is_torrent = false;

		// Check if there is any HLS media
		// This is used to determine if we should suppress some of the media types
		/** @var PostMediaEntity $PostMedia */
		foreach ($PostMedias as $PostMedia) {
			if ($PostMedia->type == PostMediaEntity::TYPE_HLS) {
				$is_hls = true;
			}
			if ($PostMedia->type == PostMediaEntity::TYPE_TORRENT) {
				$is_torrent = true;
			}
		}

		/** @var PostMediaEntity $PostMedia */
		foreach ($PostMedias as $PostMedia) {
			foreach ($links as $link) {
				if (Strings::compareLink($link, $PostMedia->url)) {
					continue 2;
				}
			}

			// Avoid adding separate media entries for previews
			foreach ($previews as $preview) {
				if (Strings::compareLink($preview, $PostMedia->url)) {
					continue 2;
				}
			}

			// Currently these two types are ignored here.
			// Posts are added differently and contacts are not displayed as attachments.
			if (in_array($PostMedia->type, [PostMediaEntity::TYPE_ACCOUNT, PostMediaEntity::TYPE_ACTIVITY])) {
				continue;
			}

			if ($is_hls && in_array($PostMedia->type, [PostMediaEntity::TYPE_VIDEO, PostMediaEntity::TYPE_TORRENT])) {
				// If there is HLS media, we don't want to show any other video or torrents.
				// This is mainly a workaround for Peertube.
				continue;
			}

			if (!empty($PostMedia->preview)) {
				$previews[] = $PostMedia->preview;
			}

			if ($PostMedia->type == PostMediaEntity::TYPE_HTML) {
				$attachments['link'][] = $PostMedia;
				continue;
			}

			if (!$local_visitor && !$this->displayMedia($PostMedia)) {
				$attachments['hidden'][] = $PostMedia;
			} elseif (in_array($PostMedia->type, [PostMediaEntity::TYPE_AUDIO, PostMediaEntity::TYPE_IMAGE, PostMediaEntity::TYPE_HLS])) {
				$attachments['visual'][] = $PostMedia;
			} elseif ($PostMedia->type == PostMediaEntity::TYPE_VIDEO) {
				if ($is_torrent) {
					// We stored older Peertube videos not as HLS, but with many different resolutions.
					// We pick a moderate one. We detect Peertube via their also existing Torrent link.
					$heights[$PostMedia->height]     = (string) $PostMedia->url;
					$video[(string) $PostMedia->url] = $PostMedia;
				} else {
					$attachments['visual'][] = $PostMedia;
				}
			} else {
				$attachments['additional'][] = $PostMedia;
			}
		}

		if (!empty($heights)) {
			ksort($heights);
			foreach ($heights as $height => $url) {
				if (empty($selected) || $height <= 480) {
					$selected = $url;
				}
			}

			if (!empty($selected)) {
				$attachments['visual'][] = $video[$selected];
				unset($video[$selected]);
				foreach ($video as $element) {
					$attachments['additional'][] = $element;
				}
			}
		}

		return $attachments;
	}

	/**
	 * Decide whether a media item should be displayed based on configuration.
	 *
	 * @param PostMediaEntity $PostMedia Media entity to check
	 * @return bool display mode
	 */
	private function displayMedia(PostMediaEntity $PostMedia): bool
	{
		if (!in_array($PostMedia->type, [PostMediaEntity::TYPE_AUDIO, PostMediaEntity::TYPE_IMAGE, PostMediaEntity::TYPE_HLS, PostMediaEntity::TYPE_VIDEO])) {
			return true;
		}

		if ($this->baseURL->isLocalUri($PostMedia->url)) {
			return $this->config->get('system', 'display_local_media');
		} else {
			return $this->config->get('system', 'display_remote_media');
		}
	}

	/**
	 * Checks whether content from the given URL may be embedded for the viewer.
	 *
	 * Locally hosted content is always allowed, external content only when the
	 * viewer enabled "Embed external media" in the display settings.
	 *
	 * @param int    $uid         Viewer user id
	 * @param string $url         URL the embed would load the content from
	 * @param bool   $isEmbedHtml Whether $url is raw embed HTML, which can reference arbitrary hosts
	 * @return bool Whether the embed may be rendered
	 */
	public function mayEmbedUrl(int $uid, string $url, bool $isEmbedHtml = false): bool
	{
		if (!$isEmbedHtml && $url !== '' && $this->baseURL->isLocalUrl($url)) {
			return true;
		}

		return $this->isExternalMediaEnabled($uid);
	}

	private function isExternalMediaEnabled(int $uid): bool
	{
		return (bool) $this->pConfig->get($uid, 'system', 'embed_external_media', true);
	}

	/**
	 * Checks whether the given media may be embedded as player/embed iframe for the viewer.
	 *
	 * @param int              $uid       Viewer user id
	 * @param PostMediaEntity $postMedia Media entity to check
	 * @return bool Whether an embed of this media may be rendered
	 */
	public function mayEmbedMedia(int $uid, PostMediaEntity $postMedia): bool
	{
		if ($this->isBlockedPlayer($postMedia)) {
			return false;
		}

		if ($postMedia->hasPlayerUrl() && $postMedia->hasPlayerHeight()) {
			return $this->mayEmbedUrl($uid, (string) $postMedia->playerUrl);
		}

		if ($postMedia->hasEmbedHtml() && !$postMedia->isPhoto()) {
			return $this->mayEmbedUrl($uid, (string) $postMedia->embedHtml, true);
		}

		return true;
	}

	/**
	 * Checks for players that are provided via oEmbed but can't be used on other sites
	 *
	 * All rules for blocked players belong here.
	 *
	 * @param PostMediaEntity $postMedia Media entity to check
	 * @return bool
	 */
	private function isBlockedPlayer(PostMediaEntity $postMedia): bool
	{
		if (!$postMedia->hasPlayerUrl() && !$postMedia->hasEmbedHtml()) {
			return false;
		}

		$playerUrl = (string) $postMedia->playerUrl;
		$embedHtml = (string) $postMedia->embedHtml;

		// Dailymotion only allows embedding with the player ID of a customer
		// @see https://developers.dailymotion.com/reference/migration-guide-new-embed-endpoint
		$blocked = preg_match('~//(geo\.dailymotion\.com/player\.html|(www\.)?dailymotion\.com/embed/)~', $playerUrl . ' ' . $embedHtml) === 1;

		return $this->eventDispatcher->dispatch(new BlockPlayerEvent((string) $postMedia->url, $playerUrl, $embedHtml, $blocked))->isBlocked();
	}

	/**
	 * Create a PostMedia entity from a remote URL using siteinfo parsing.
	 *
	 * @param string $url Remote resource URL
	 * @return PostMediaEntity Created media entity
	 */
	public function createFromUrl(string $url): PostMediaEntity
	{
		$data  = ParseUrl::getSiteinfoCached($url);
		$media = $this->getFactory()->createFromParseUrl($data);
		return $this->fetchAdditionalData($media);
	}

	/**
	 * Fetch additional metadata for a PostMedia and return an updated entity.
	 *
	 * @param PostMediaEntity $postMedia Media entity to enrich
	 * @return PostMediaEntity Enriched media entity
	 */
	public function fetchAdditionalData(PostMediaEntity $postMedia): PostMediaEntity
	{
		$data = $this->getFields($postMedia, true);
		$data = Post\Media::fetchAdditionalData($data);
		return $this->getFactory()->createFromTableRow($data);
	}

	/**
	 * Sanitize media data and return an updated entity.
	 *
	 * @param PostMediaEntity $postMedia Media entity to sanitize
	 * @return PostMediaEntity Sanitized media entity
	 */
	public function sanitizeData(PostMediaEntity $postMedia): PostMediaEntity
	{
		$data = $this->getFields($postMedia, true);

		if ($data['author-name'] === $data['publisher-name']) {
			$data['author-name'] = '';
		}

		if ($data['author-url'] === $data['publisher-url']) {
			$data['author-url'] = '';
		}

		$parts = parse_url((string) $data['url']);
		if (!empty($parts['scheme']) && !empty($parts['host'])) {
			if (empty($data['publisher-name'])) {
				$data['publisher-name'] = $parts['host'];
			}
			if (empty($data['publisher-url']) || empty(parse_url((string) $data['publisher-url'], PHP_URL_SCHEME))) {
				$data['publisher-url'] = $parts['scheme'] . '://' . $parts['host'];

				if (!empty($parts['port'])) {
					$data['publisher-url'] .= ':' . $parts['port'];
				}
			}
		}

		if (isset($data['name'])) {
			$data['name'] = strip_tags($data['name']);
		} else {
			$data['name'] = $data['url'];
		}
		$data['name'] = str_replace(['http://', 'https://'], '', $data['name']);

		return $this->getFactory()->createFromTableRow($data);
	}

	/**
	 * Replace `[embed]` link placeholders in the provided HTML with embed markup.
	 *
	 * @param string $html HTML that may contain anchor tags with class `embed`
	 * @param int $uid Viewer user id used for personal preferences
	 * @param int $uri_id URI id of the item being rendered
	 * @param bool $local_visitor Whether the viewer is local
	 * @param string $authorUrl Author profile of a restricted remote post, see isStreamed()
	 * @return string Modified HTML with embeds replaced
	 */
	public function addEmbed(string $html, int $uid, int $uri_id, bool $local_visitor = true, string $authorUrl = ''): string
	{
		if ($html == '') {
			return $html;
		}

		$changed = false;

		$tmp = new DOMDocument();
		$doc = new DOMDocument();
		@$doc->loadHTML(HTML::toNumericEntities('<span>' . $html . '</span>'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
		$xpath = new DOMXPath($doc);
		$list  = $xpath->query('//a[@class="embed"]');
		foreach ($list as $node) {
			$href = '';
			if ($node->attributes->length) {
				foreach ($node->attributes as $attribute) {
					if ($attribute->name == 'href') {
						$href = $attribute->value;
						break;
					}
				}
			}
			if (empty($href)) {
				continue;
			}

			if ($uri_id > 0) {
				$media = $this->selectByURL($uri_id, $href, [PostMediaEntity::TYPE_HTML, PostMediaEntity::TYPE_AUDIO, PostMediaEntity::TYPE_VIDEO, PostMediaEntity::TYPE_HLS]);
			}
			if (!isset($media)) {
				$media = $this->createFromUrl($href);
				if ($uri_id > 0) {
					$fields = $this->getFields($media);

					$fields['uri-id'] = $uri_id;

					$result = Post\Media::insert($fields);
					$this->logger->debug('Media is now assigned to this post', ['uri-id' => $uri_id, 'uid' => $uid, 'result' => $result, 'fields' => $fields]);
				}
			}

			if (!$local_visitor && !$this->displayMedia($media)) {
				$player = '<span></span>';
			} elseif ($media->type === PostMediaEntity::TYPE_AUDIO) {
				$player = $this->getAudioAttachment($media, $uid, $authorUrl);
			} elseif (in_array($media->type, [PostMediaEntity::TYPE_VIDEO, PostMediaEntity::TYPE_HLS])) {
				$player = $this->getVideoAttachment($media, $uid, $authorUrl);
			} elseif ($local_visitor && !$this->mayEmbedMedia($uid, $media)) {
				if ($this->containsOtherLink($xpath, [$href, (string) $media->url])) {
					$node->parentNode->removeChild($node);
					$changed = true;
					continue;
				}
				$player = $this->getLinkAttachment($media);
			} elseif ($local_visitor && $media->hasPlayerUrl() && $media->hasPlayerHeight()) {
				$player = $this->getPlayerIframe($media);
			} elseif ($local_visitor && $media->hasEmbedHtml() && !$media->isPhoto()) {
				$player = $this->getEmbedIframe($media);
			} else {
				$player = $this->getLinkAttachment($media);
			}
			if ($player === '') {
				continue;
			}
			@$tmp->loadHTML(HTML::toNumericEntities($player), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
			$div      = $tmp->documentElement;
			$imported = $doc->importNode($div, true);
			$node->parentNode->replaceChild($imported, $node);
			$changed = true;
		}

		if (!$changed) {
			return $html;
		}

		$html = trim($doc->saveHTML());
		if (str_starts_with($html, '<span>') && str_ends_with($html, '</span>')) {
			$html = substr($html, 6, -7);
		}
		return $html;
	}

	/**
	 * Checks whether the document contains a regular (not embedded) link to one of the given URLs.
	 *
	 * @param DOMXPath $xpath XPath object of the document
	 * @param string[] $urls  URLs to search for
	 * @return bool
	 */
	private function containsOtherLink(DOMXPath $xpath, array $urls): bool
	{
		foreach ($xpath->query('//a[@href and not(@class="embed")]') as $link) {
			foreach ($urls as $url) {
				if (Strings::compareLink($this->getNodeAttribute($link, 'href'), $url)) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Render a video attachment as HTML.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @param int $uid Viewer user id
	 * @param string $authorUrl Author profile of a restricted remote post, see isStreamed()
	 * @return string HTML snippet for the video attachment
	 */
	public function getVideoAttachment(PostMediaEntity $postMedia, int $uid, string $authorUrl = ''): string
	{
		if (!$this->mayEmbedUrl($uid, (string) $postMedia->url)) {
			return $this->getFileAttachment($postMedia, $uid);
		}

		$embed = $this->pConfig->get($uid, 'system', 'embed_media', false) && $this->isExternalMediaEnabled($uid) && !$this->isBlockedPlayer($postMedia);

		if ($embed && $postMedia->hasPlayerUrl() && $postMedia->hasPlayerHeight()) {
			$media = $this->getPlayerIframe($postMedia);
		} elseif ($embed && $postMedia->hasEmbedHtml() && !$postMedia->isPhoto()) {
			$media = $this->getEmbedIframe($postMedia);
		} else {
			$media = $this->getVideoPlayer($postMedia, $uid, $authorUrl);
		}
		return $media;
	}

	/**
	 * Render the local player for audio or video, independent from the setting to embed external media.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @param int $uid Viewer user id
	 * @param string $authorUrl Author profile of a restricted remote post, see isStreamed()
	 * @return string HTML snippet for the player or the consent placeholder
	 */
	public function getPlayer(PostMediaEntity $postMedia, int $uid, string $authorUrl = ''): string
	{
		return $postMedia->type === PostMediaEntity::TYPE_AUDIO ? $this->getAudioPlayer($postMedia, $uid, $authorUrl) : $this->getVideoPlayer($postMedia, $uid, $authorUrl);
	}

	/**
	 * Render the local video player.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @param int $uid Viewer user id
	 * @param string $authorUrl Author profile of a restricted remote post, see isStreamed()
	 * @return string HTML snippet for the player or the consent placeholder
	 */
	private function getVideoPlayer(PostMediaEntity $postMedia, int $uid, string $authorUrl): string
	{
		if ($postMedia->width === 0 && $postMedia->height === 0) {
			return $this->getAudioPlayer($postMedia, $uid, $authorUrl);
		}

		if ($postMedia->id && ($postMedia->preview || ($postMedia->blurhash && $this->config->get('system', 'ffmpeg_installed')))) {
			$preview_url = $this->baseURL . $postMedia->getPreviewPath(Proxy::SIZE_MEDIUM);
		} else {
			$preview_url = '';
		}

		if ($this->config->get('system', 'videojs')) {
			$template = 'content/videojs.tpl';
		} else {
			$template = $postMedia->type == PostMediaEntity::TYPE_HLS ? 'content/hls.tpl' : 'content/video.tpl';
		}
		$style    = 'aspect-ratio:' . $postMedia->width . '/' . $postMedia->height . ';';
		$streamed = $this->isStreamed($postMedia, $authorUrl);
		$src      = $postMedia->type == PostMediaEntity::TYPE_HLS
			? Post\Media::resolvePlaylistUrl((string) $postMedia->url)
			: (string) $postMedia->url;
		$media = Renderer::replaceMacros(Renderer::getMarkupTemplate($template), [
			'$video' => [
				'id'          => $postMedia->id,
				'src'         => $streamed ? $this->getPlaybackUrl($postMedia, true) : $src,
				'streamed'    => $streamed,
				'name'        => $postMedia->name ?: $postMedia->url,
				'preview'     => $preview_url,
				'mime'        => (string) $postMedia->mimetype,
				'height'      => 'auto',
				'width'       => '100%',
				'style'       => $style,
				'description' => $postMedia->description,
			],
		]);

		return $this->gateExternalMedia($media, $src, (string) $postMedia->url, $uid, $style, 'auto', '100%', $preview_url);
	}

	/**
	 * Build the iframe for the external player or the embed code of the given media.
	 *
	 * @param PostMediaEntity $postMedia Media entity providing the player URL or the embed code
	 * @return string HTML markup for the iframe or an empty string when the media can't be embedded
	 */
	public function getEmbedPlayer(PostMediaEntity $postMedia): string
	{
		if ($postMedia->hasPlayerUrl() && $postMedia->hasPlayerHeight()) {
			return $this->getPlayerIframe($postMedia);
		}

		if ($postMedia->hasEmbedHtml() && !$postMedia->isPhoto()) {
			return $this->getEmbedIframe($postMedia);
		}

		return '';
	}

	/**
	 * Build an iframe-based player markup for the given media.
	 *
	 * @param PostMediaEntity $postMedia Media entity providing player URL and dimensions
	 * @return string HTML markup for the iframe player
	 */
	public function getPlayerIframe(PostMediaEntity $postMedia): string
	{
		if ($postMedia->playerUrl == '') {
			return '';
		}

		$iframe_style = '';
		$height       = '100%';
		$width        = '100%';

		if ($postMedia->isVideo()) {
			if ($postMedia->hasPlayerWidth() && $postMedia->hasPlayerHeight()) {
				$iframe_style .= 'aspect-ratio:' . $postMedia->playerWidth . '/' . $postMedia->playerHeight . ';';
				if ($postMedia->playerWidth < $postMedia->playerHeight) {
					$height = $postMedia->playerHeight;
					$width  = '';
				} else {
					$height = '';
				}
			}
		} else {
			if ($postMedia->hasPlayerHeight()) {
				$height = $postMedia->playerHeight . 'px';
			}
			if ($postMedia->hasPlayerWidth()) {
				$width = $postMedia->playerWidth . 'px';
			}
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/iframe.tpl'), [
			'src'          => $postMedia->playerUrl,
			'height'       => $height,
			'width'        => $width,
			'iframe_style' => $iframe_style,
			'host'         => $this->getUrlHost((string) $postMedia->playerUrl),
			'preview'      => $postMedia->preview && $postMedia->id ? $this->baseURL . $postMedia->getPreviewPath(Proxy::SIZE_MEDIUM) : '',
			'link'         => (string) $postMedia->url,
		]);
	}

	/**
	 * Build an iframe wrapper for embed HTML provided by the media.
	 *
	 * @param PostMediaEntity $postMedia Media entity containing embed HTML and dimensions
	 * @return string Rendered iframe embedding the media
	 */
	public function getEmbedIframe(PostMediaEntity $postMedia): string
	{
		if ($postMedia->embedHtml == '') {
			return '';
		}

		$iframe_style = '';
		$height       = '100%';
		$width        = '100%';

		if ($postMedia->isVideo()) {
			if ($postMedia->hasEmbedWidth() && $postMedia->hasEmbedHeight()) {
				$iframe_style .= 'aspect-ratio:' . $postMedia->embedWidth . '/' . $postMedia->embedHeight . ';';
				if ($postMedia->embedWidth < $postMedia->embedHeight) {
					$height = $postMedia->embedHeight;
					$width  = '';
				} else {
					$height = '';
				}
			}
		} else {
			if ($postMedia->hasEmbedHeight()) {
				$height = $postMedia->embedHeight . 'px';
			}
			if ($postMedia->hasEmbedWidth()) {
				$width = $postMedia->embedWidth . 'px';
			}
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate($postMedia->embedHeight ? 'content/embed-iframe.tpl' : 'content/embed-iframe-resize.tpl'), [
			'id'           => 'iframe-' . hash('md5', (string) $postMedia->embedHtml),
			'src'          => $postMedia->embedHtml,
			'height'       => $height,
			'width'        => $width,
			'iframe_style' => $iframe_style,
			// The embed HTML can load content from arbitrary hosts, so there is no host that could be trusted for it
			'host'    => '',
			'preview' => $postMedia->preview && $postMedia->id ? $this->baseURL . $postMedia->getPreviewPath(Proxy::SIZE_MEDIUM) : '',
			'link'    => (string) $postMedia->url,
		]);
	}

	/**
	 * Replaces iframes from untrusted hosts with a consent placeholder.
	 *
	 * Runs after item bodies are cached (like addEmbed()), because both cached
	 * attachment iframes and freshly rendered embeds need to be gated per
	 * viewer instead of once for whoever happened to fill the render cache.
	 *
	 * @param string $html HTML that may contain `<iframe class="embed">` tags carrying a `data-host` attribute
	 * @param int $uid Viewer user id used for the trusted host list
	 * @return string Modified HTML with untrusted iframes replaced by a placeholder
	 */
	public function gateEmbeddedIframes(string $html, int $uid): string
	{
		// Guests have no way to decide, so they are never asked
		if ($uid == 0 || $html == '' || !str_contains($html, '<iframe')) {
			return $html;
		}

		$changed = false;

		$tmp = new DOMDocument();
		$doc = new DOMDocument();
		@$doc->loadHTML(HTML::toNumericEntities('<span>' . $html . '</span>'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
		$xpath = new DOMXPath($doc);
		$list  = $xpath->query('//iframe[@class="embed"]');
		foreach ($list as $iframe) {
			$host = $this->getNodeAttribute($iframe, 'data-host');
			if ($host !== '' && $this->isTrustedHost($uid, $host)) {
				continue;
			}

			$target = $iframe->parentNode;
			if ($target->nodeName !== 'span' || $this->getNodeAttribute($target, 'class') !== 'embedded-media') {
				$target = $iframe;
			}

			$placeholder = $this->renderPlaceholder(
				$host,
				$this->getNodeAttribute($iframe, 'data-preview'),
				$doc->saveHTML($target),
				$this->getNodeAttribute($iframe, 'style'),
				$this->getNodeAttribute($iframe, 'height'),
				$this->getNodeAttribute($iframe, 'width'),
				$this->getNodeAttribute($iframe, 'data-link'),
			);

			@$tmp->loadHTML(HTML::toNumericEntities($placeholder), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
			$imported = $doc->importNode($tmp->documentElement, true);
			$target->parentNode->replaceChild($imported, $target);
			$changed = true;
		}

		if (!$changed) {
			return $html;
		}

		$html = trim($doc->saveHTML());
		if (str_starts_with($html, '<span>') && str_ends_with($html, '</span>')) {
			$html = substr($html, 6, -7);
		}
		return $html;
	}

	/**
	 * Reads an attribute value off a DOM node without requiring it to be typed as DOMElement.
	 *
	 * @param mixed $node Node to read the attribute from
	 * @param string $name Attribute name
	 * @return string Attribute value, or an empty string if absent
	 */
	private function getNodeAttribute($node, string $name): string
	{
		return $node->attributes?->getNamedItem($name)->nodeValue ?? '';
	}

	/**
	 * Checks whether the given host is on the viewer's trusted iframe host list.
	 *
	 * @param int $uid Viewer user id
	 * @param string $host Hostname to check
	 * @return bool
	 */
	private function isTrustedHost(int $uid, string $host): bool
	{
		$trusted = $this->pConfig->get($uid, 'system', 'trusted_iframe_hosts', []);

		return in_array(strtolower($host), array_map(strtolower(...), (array) $trusted), true);
	}

	/**
	 * Wraps a rendered video/audio tag in a consent placeholder, unless it points to a local or trusted host.
	 *
	 * Unlike the iframe attachment path, getVideoAttachment() and getAudioAttachment() only ever run after
	 * the item body has been cached (see addVisualAttachments() in Item::prepareBody()), so gating here
	 * directly is safe and doesn't need the generic post-cache pass that gateEmbeddedIframes() uses.
	 *
	 * @param string $media Rendered <video>/<audio> markup to gate
	 * @param string $src URL the markup finally loads the media from, which decides about the host
	 * @param string $link URL of the media, offered as link to the source
	 * @param int $uid Viewer user id
	 * @param string $iframe_style Inline style applied to the video wrapper, mirrored on the placeholder
	 * @param string $height Height applied to the video wrapper, mirrored on the placeholder
	 * @param string $width Width applied to the video wrapper, mirrored on the placeholder
	 * @param string $preview Preview image URL
	 * @return string Either the unchanged markup or a consent placeholder
	 */
	private function gateExternalMedia(string $media, string $src, string $link, int $uid, string $iframe_style = '', string $height = '', string $width = '', string $preview = ''): string
	{
		$host = $this->getUrlHost($src);

		// Guests have no way to decide, so they are never asked
		if ($uid == 0 || $this->baseURL->isLocalUrl($src) || ($host !== '' && $this->isTrustedHost($uid, $host))) {
			return $media;
		}

		return $this->renderPlaceholder($host, $preview, $media, $iframe_style, $height, $width, $link, true);
	}

	/**
	 * Renders the consent placeholder for external content.
	 *
	 * Without a host there is nothing that could be trusted permanently, so only "Once" is offered then.
	 *
	 * @param string $host Host the content is loaded from, empty if it isn't known
	 * @param string $preview Preview image URL
	 * @param string $iframe Markup that replaces the placeholder after consent
	 * @param string $iframe_style Inline style mirrored on the placeholder
	 * @param string $height Height mirrored on the placeholder
	 * @param string $width Width mirrored on the placeholder
	 * @param string $link URL of the source, offered as plain link
	 * @param bool $contain Whether the preview should be contained instead of covering the placeholder
	 * @return string Rendered placeholder
	 */
	private function renderPlaceholder(string $host, string $preview, string $iframe, string $iframe_style, string $height, string $width, string $link, bool $contain = false): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/iframe-placeholder.tpl'), [
			'host'                => $host,
			'preview'             => $preview,
			'contain'             => $contain,
			'link'                => $link,
			'iframe'              => $iframe,
			'iframe_style'        => $iframe_style,
			'height'              => $height,
			'width'               => $width,
			'form_security_token' => BaseModule::getFormSecurityToken('trustedhosts-add'),
			'question'            => $host === '' ? $this->l10n->t('Show external content?') : $this->l10n->t('Show external content from %s?', $host),
			'once'                => $this->l10n->t('Once'),
			'always'              => $this->l10n->t('Always'),
		]);
	}

	/**
	 * Extracts the host of an URL, including protocol-relative ones.
	 *
	 * @param string $url URL to get the host from
	 * @return string Lowercased host in punycode, empty if there is none
	 */
	private function getUrlHost(string $url): string
	{
		$url = trim($url);
		if (str_starts_with($url, '//')) {
			$url = 'https:' . $url;
		}

		$host = mb_strtolower((string) parse_url($url, PHP_URL_HOST));
		if ($host !== '' && function_exists('idn_to_ascii')) {
			$host = (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
		}

		return $host;
	}

	/**
	 * Render an audio attachment as HTML.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @param int $uid Viewer user id
	 * @param string $authorUrl Author profile of a restricted remote post, see isStreamed()
	 * @return string HTML snippet for the audio player
	 */
	public function getAudioAttachment(PostMediaEntity $postMedia, int $uid, string $authorUrl = ''): string
	{
		if (!$this->mayEmbedUrl($uid, (string) $postMedia->url)) {
			return $this->getFileAttachment($postMedia, $uid);
		}

		return $this->getAudioPlayer($postMedia, $uid, $authorUrl);
	}

	/**
	 * Render the local audio player.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @param int $uid Viewer user id
	 * @param string $authorUrl Author profile of a restricted remote post, see isStreamed()
	 * @return string HTML snippet for the player or the consent placeholder
	 */
	private function getAudioPlayer(PostMediaEntity $postMedia, int $uid, string $authorUrl): string
	{
		$streamed = $this->isStreamed($postMedia, $authorUrl);

		$media = Renderer::replaceMacros(Renderer::getMarkupTemplate('content/audio.tpl'), [
			'$audio' => [
				'id'       => $postMedia->id,
				'src'      => $this->getPlaybackUrl($postMedia, $streamed),
				'streamed' => $streamed,
				'name'     => $postMedia->name ?: $postMedia->url,
				'mime'     => (string) $postMedia->mimetype,
			],
		]);

		return $this->gateExternalMedia($media, (string) $postMedia->url, (string) $postMedia->url, $uid);
	}

	/**
	 * Get the link media for the page of an external video that has got an external player
	 *
	 * @param PostMediaEntity      $video
	 * @param PostMediasCollection $links Link media of the post
	 * @param array                $item  Post that contains the video
	 * @return PostMediaEntity|null Link media or null if the video can't be represented by a link
	 */
	public function getVideoCard(PostMediaEntity $video, PostMediasCollection $links, array $item): ?PostMediaEntity
	{
		if (!in_array($video->type, [PostMediaEntity::TYPE_VIDEO, PostMediaEntity::TYPE_HLS]) || (!($video->hasPlayerUrl() && $video->hasPlayerHeight()) && !$video->hasEmbedHtml())) {
			return null;
		}

		$plink = (string) ($item['plink'] ?? '');
		if (!Network::isValidHttpUrl($plink) || $this->baseURL->isLocalUrl($plink)) {
			return null;
		}

		/** @var PostMediaEntity $link */
		foreach ($links as $link) {
			if (Strings::compareLink((string) $link->url, $plink)) {
				return $link;
			}
		}

		return $this->getFactory()->createLinkFromVideo($video, $plink, $item['title'] ?? '', $item['author-name'] ?? '', $item['author-link'] ?? '');
	}

	/**
	 * Render the media as a file attachment.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @param int             $uid       Viewer user id
	 * @return string HTML snippet for the file attachment
	 */
	private function getFileAttachment(PostMediaEntity $postMedia, int $uid): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/attachments.tpl'), [
			'$collapsible' => false,
			'$open'        => true,
			'$summary'     => '',
			'$attachments' => [$this->getFileAttachmentData($postMedia, (string) $postMedia->url, $uid)],
		]);
	}

	/**
	 * Get the template data for a file attachment.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @param string          $url       URL the attachment links to
	 * @param int             $uid       Viewer user id
	 * @return array{url: string, name: string, size: string, kind: string, type: string, preview: string, player: string} Data for an entry in the attachments template
	 */
	public function getFileAttachmentData(PostMediaEntity $postMedia, string $url, int $uid): array
	{
		$kind = FileKind::fromMimeType($postMedia->mimetype);

		// The preview is delivered by this system, a blurhash can only be rendered when the dimensions are known
		$has_preview = $postMedia->id && ($postMedia->preview || ($postMedia->blurhash && $postMedia->width && $postMedia->height));

		return [
			'url'     => strip_tags($url),
			'name'    => trim(mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $postMedia->description ?? '')), 0, 100, '…') ?: $postMedia->name ?? '' ?: basename(parse_url((string) $postMedia->url, PHP_URL_PATH) ?: (string) $postMedia->url)),
			'size'    => $postMedia->size ? Strings::formatBytes($postMedia->size) : '',
			'kind'    => $kind->value,
			'type'    => $kind->label($this->l10n),
			'preview' => $has_preview ? $this->baseURL . $postMedia->getPreviewPath(Proxy::SIZE_THUMB) : '',
			'player'  => $uid && $postMedia->id && $postMedia->isPlayable() ? $this->baseURL . '/media/player/' . $postMedia->id : '',
		];
	}

	/**
	 * Check whether an audio or video file has to be streamed by this server.
	 *
	 * The server of the author denies restricted files to the browser, because it doesn't know the viewer.
	 * Module\Media\Stream fetches these files with the signature of the viewer.
	 *
	 * @param PostMediaEntity $postMedia Media entity to play
	 * @param string $authorUrl Author profile of a restricted remote post, empty when no authentication is needed
	 */
	public function isStreamed(PostMediaEntity $postMedia, string $authorUrl): bool
	{
		// Media that is not stored yet has no id
		if ($authorUrl === '' || !$postMedia->id || !in_array($postMedia->type, [PostMediaEntity::TYPE_AUDIO, PostMediaEntity::TYPE_VIDEO], true)) {
			return false;
		}

		$url = (string) $postMedia->url;
		if ($this->baseURL->isLocalUrl($url)) {
			return false;
		}

		// Files on other servers are not protected by the server of the author
		return parse_url($authorUrl, PHP_URL_HOST) === parse_url($url, PHP_URL_HOST);
	}

	private function getPlaybackUrl(PostMediaEntity $postMedia, bool $streamed): string
	{
		return $streamed ? $this->baseURL . '/media/stream/' . $postMedia->id : (string) $postMedia->url;
	}

	/**
	 * Render a generic link attachment.
	 *
	 * @param PostMediaEntity $postMedia Media entity to render
	 * @return string HTML snippet for the link attachment
	 */
	public function getLinkAttachment(PostMediaEntity $postMedia): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/link.tpl'), [
			'$url'   => $postMedia->url,
			'$title' => $postMedia->name,
		]);
	}
}
