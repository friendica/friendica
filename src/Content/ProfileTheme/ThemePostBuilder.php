<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\App\BaseURL;
use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\ProfileTheme\Repository\BlogPosts;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\Item;
use Friendica\Util\Proxy;

/**
 * Converts a post to the data that is provided to the themes.
 *
 * Friendica has no fixed post types like Tumblr, so the type is chosen by the content.
 *
 * @phpstan-import-type Post from TumblrScopeBuilder
 * @phpstan-import-type Photo from TumblrScopeBuilder
 * @phpstan-import-type DateNames from TumblrScopeBuilder
 * @phpstan-import-type Media from TumblrScopeBuilder
 * @phpstan-import-type Link from TumblrScopeBuilder
 * @phpstan-import-type Reshare from TumblrScopeBuilder
 */
final readonly class ThemePostBuilder
{
	public function __construct(
		private ThemeHtmlRenderer $renderer,
		private ThemeUrls $urls,
		private BaseURL $baseUrl,
		private L10n $l10n,
		private IHandleUserSessions $session,
	) {}

	/**
	 * @param array                     $owner       Owner of the blog
	 * @param array                     $entry       Post or reshare activity of the owner
	 * @param array                     $content     The displayed post, differs from the entry for reshares
	 * @param ?array                    $quoted      Post that is quoted by the content, with "hidden-media"
	 * @param array<string, PostMedias> $attachments Result of PostMedia::splitAttachments() for the content
	 * @param string[]                  $tags
	 * @param array[]                   $notes       Comments, likes, reactions and reshares of the content, with "hidden-media"
	 *
	 * @return Post
	 */
	public function build(array $owner, array $entry, array $content, ?array $quoted, array $attachments, array $tags, int $reactions, array $notes = []): array
	{
		$body    = $this->renderer->cleanBody((string) $content['body'], $attachments['hidden']);
		$warning = $this->renderer->getWarning($content) ?: ($quoted !== null ? $this->renderer->getWarning($quoted) : '');

		$created = (new \DateTimeImmutable($entry['created'], new \DateTimeZone('UTC')))->setTimezone($this->getTimezone($owner));

		return [
			'id'            => $entry['uri-id'],
			'url'           => $this->urls->getPost($owner['nickname'], $entry['guid']),
			'created'       => $created,
			'date_names'    => $this->getDateNames($created),
			'relative_date' => $this->l10n->relativeTime($entry['created'], false),
			'title'         => (string) $content['title'],
			'source'        => '',
			'reshare'       => $content['uri-id'] === $entry['uri-id'] ? null : $this->buildReshare($content),
			'tags'          => array_map(fn (string $tag): array => ['name' => $tag, 'url' => $this->urls->getTag($owner['nickname'], $tag)], $tags),
			'reactions'     => $reactions,
			'buttons'       => [
				'url'     => $this->urls->getDisplay($content['guid']),
				'like'    => $this->l10n->t('Like'),
				'reshare' => $this->l10n->t('Reshare'),
			],
			'notes' => $this->renderer->renderNotes($notes, $created->getTimezone(), count($notes) >= BlogPosts::MAX_NOTES ? $this->urls->getDisplay($content['guid']) : ''),
			...$this->buildContent($content, $body, $quoted, $attachments, $warning),
		];
	}

	/**
	 * @return \DateTimeZone Timezone of the visitor, for guests the one of the owner
	 */
	public function getTimezone(array $owner): \DateTimeZone
	{
		return new \DateTimeZone($this->session->get('timezone') ?: $owner['timezone'] ?: 'UTC');
	}

	/**
	 * @return DateNames
	 */
	public function getDateNames(\DateTimeInterface $date): array
	{
		// The formatter converts to the timezone of the visitor, this time is on the same day nearly everywhere
		$names = explode('|', $this->l10n->formatDateTimeByPattern($date->format('Y-m-d') . ' 10:30:00', 'EEEE|EEE|LLLL|LLL'));

		return [
			'day'         => $names[0],
			'short_day'   => $names[1],
			'month'       => $names[2],
			'short_month' => $names[3],
			// Only English uses "1st" and "2nd"
			'suffix' => str_starts_with($this->l10n->getCurrentLang(), 'en') ? $date->format('S') : '',
		];
	}

	/**
	 * @param array<string, PostMedias> $attachments
	 *
	 * @return array{type: string, body: string, embed: string, media: ?Media, photos: list<Photo>, link: ?Link}
	 */
	private function buildContent(array $content, string $body, ?array $quoted, array $attachments, string $warning): array
	{
		$photos    = [];
		$players   = [];
		$links     = [];
		$firstType = '';
		$player    = null;
		$hasInline = false;

		foreach ($attachments['visual'] as $media) {
			if ($this->isInBody($body, $media)) {
				$hasInline = true;
			} elseif ($media->type === PostMedia::TYPE_IMAGE) {
				$photos[] = $this->buildPhoto($media);
			} elseif ($media->type === PostMedia::TYPE_HLS) {
				// Browsers need JavaScript to play these streams
				$links[] = $this->buildLink($media);
			} else {
				$firstType = $firstType ?: ($media->type === PostMedia::TYPE_AUDIO ? 'audio' : 'video');
				$player ??= $this->buildMedia($media);
				$players[] = $this->renderer->renderPlayer($media);
			}
		}

		$pages = [];
		foreach ($attachments['link'] as $media) {
			$pages[] = $this->buildLink($media);
		}

		$type  = 'text';
		$embed = '';
		$link  = null;
		$shown = [];

		// The other types have no title, and media inside of the text can't be separated from it
		if (!$content['title'] && $warning === '' && !$hasInline) {
			if ($players !== []) {
				$type  = $firstType;
				$embed = array_shift($players);
			} elseif ($photos !== []) {
				$type   = count($photos) === 1 ? 'photo' : 'photoset';
				$shown  = $photos;
				$photos = [];
			} elseif ($quoted === null && ($pages !== [] || $links !== [])) {
				$type = 'link';
				$link = $pages !== [] ? array_shift($pages) : array_shift($links);
			}
		}

		$links = [...$links, ...array_values(array_filter($pages, fn (array $page): bool => !Item::containsLink($body, $page['url'])))];
		$html  = $this->renderer->renderBody($content['uri-id'], $body, $quoted);

		$hint = '';
		if (count($attachments['hidden']) > 0) {
			$hint = $this->renderer->getHiddenMediaHint($content);
		} elseif ($quoted !== null && count($quoted['hidden-media']) > 0) {
			$hint = $this->renderer->getHiddenMediaHint($quoted);
		}

		return [
			'type'   => $type,
			'body'   => $this->renderer->renderContent($html, $photos, $players, $links, $warning, $hint),
			'embed'  => $embed,
			'media'  => $embed !== '' ? $player : null,
			'photos' => $shown,
			'link'   => $link,
		];
	}

	private function isInBody(string $body, PostMedia $media): bool
	{
		return Item::containsLink($body, (string) $media->url, $media->type)
			|| ($media->preview && Item::containsLink($body, (string) $media->preview, $media->type));
	}

	/**
	 * @return Photo
	 */
	private function buildPhoto(PostMedia $media): array
	{
		return [
			'url'    => $this->baseUrl . $media->getPhotoPath(),
			'width'  => (int) $media->width,
			'height' => (int) $media->height,
			'alt'    => (string) $media->description,
		];
	}

	/**
	 * @return Media
	 */
	private function buildMedia(PostMedia $media): array
	{
		return [
			'url'     => (string) $media->url,
			'preview' => $media->preview ? $this->baseUrl . $media->getPreviewPath(Proxy::SIZE_MEDIUM) : '',
			'name'    => (string) $media->name,
			'author'  => (string) $media->authorName,
		];
	}

	/**
	 * @return Link
	 */
	private function buildLink(PostMedia $media): array
	{
		return [
			'url'         => (string) $media->url,
			'name'        => (string) $media->name,
			'description' => (string) $media->description,
			'image'       => $media->preview ? $this->baseUrl . $media->getPreviewPath(Proxy::SIZE_MEDIUM) : '',
			'author'      => $media->authorName ?: (string) $media->publisherName,
		];
	}

	/**
	 * @return Reshare
	 */
	private function buildReshare(array $content): array
	{
		return [
			'name'   => $content['author-nick'],
			'title'  => $content['author-name'],
			'url'    => $content['author-link'],
			'avatar' => $this->baseUrl . '/photo/contact/' . Proxy::PIXEL_SMALL . '/' . $content['author-id'],
			'post'   => $this->renderer->getPlink($content) ?: $this->urls->getDisplay($content['guid']),
		];
	}
}
