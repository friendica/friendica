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
use Friendica\Content\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Content\ProfileTheme\ValueObject\DateNames;
use Friendica\Content\ProfileTheme\ValueObject\Link;
use Friendica\Content\ProfileTheme\ValueObject\Person;
use Friendica\Content\ProfileTheme\ValueObject\Photo;
use Friendica\Content\ProfileTheme\ValueObject\Player;
use Friendica\Content\ProfileTheme\ValueObject\Post;
use Friendica\Content\ProfileTheme\ValueObject\Reshare;
use Friendica\Content\Text\BBCode;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\Item;
use Friendica\Util\Network;
use Friendica\Util\Proxy;

/**
 * Converts a post to the data that is provided to the themes.
 *
 * Friendica has no fixed post types like Tumblr, so the type is chosen by the content.
 */
final readonly class ThemePostBuilder
{
	public function __construct(
		private ThemeHtmlRenderer $renderer,
		private PostMediaRepository $postMedia,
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
	 * @param array<string, PostMedias> $attachments Result of PostMedia::splitMedia() for the content
	 * @param string[]                  $tags
	 * @param array[]                   $notes       Comments, likes, reactions and reshares of the content, with "hidden-media"
	 * @param bool                      $hasAllNotes False when some notes are missing in the list
	 */
	public function build(array $owner, array $entry, array $content, ?array $quoted, array $attachments, array $tags, int $reactions, array $notes = [], bool $hasAllNotes = true): Post
	{
		$body    = $this->renderer->cleanBody((string) $content['body'], $attachments['hidden']);
		$warning = $this->renderer->getWarning($content) ?: ($quoted !== null ? $this->renderer->getWarning($quoted) : '');

		$created = (new \DateTimeImmutable($entry['created'], new \DateTimeZone('UTC')))->setTimezone($this->getTimezone($owner));

		return new Post(
			...$this->buildContent($content, $body, $quoted, $attachments, $warning),
			id: $entry['uri-id'],
			url: $this->urls->getPost($owner['nickname'], $entry['guid']),
			created: $created,
			relativeDate: $this->l10n->relativeTime($entry['created'], false),
			dateNames: $this->getDateNames($created),
			buttons: [
				'url'     => $this->urls->getDisplay($content['guid']),
				'like'    => $this->l10n->t('Like'),
				'reshare' => $this->l10n->t('Reshare'),
			],
			title: (string) $content['title'],
			reshare: $content['uri-id'] === $entry['uri-id'] ? null : $this->buildReshare($content),
			tags: array_map(fn (string $tag): array => ['name' => $tag, 'url' => $this->urls->getTag($owner['nickname'], $tag)], $tags),
			reactions: $reactions,
			notes: $this->renderer->renderNotes($notes, $created->getTimezone(), $hasAllNotes ? '' : $this->urls->getDisplay($content['guid'])),
			authorIds: [$content['author-id'], $content['owner-id']],
		);
	}

	/**
	 * @return \DateTimeZone Timezone of the visitor, for guests the one of the owner
	 */
	public function getTimezone(array $owner): \DateTimeZone
	{
		return new \DateTimeZone($this->session->get('timezone') ?: $owner['timezone'] ?: 'UTC');
	}

	public function getDateNames(\DateTimeInterface $date): DateNames
	{
		// The formatter converts to the timezone of the visitor, this time is on the same day nearly everywhere
		$names = explode('|', $this->l10n->formatDateTimeByPattern($date->format('Y-m-d') . ' 10:30:00', 'EEEE|EEE|LLLL|LLL'));

		return new DateNames(
			day: $names[0],
			shortDay: $names[1],
			month: $names[2],
			shortMonth: $names[3],
			// Only English uses "1st" and "2nd"
			suffix: str_starts_with($this->l10n->getCurrentLang(), 'en') ? $date->format('S') : '',
		);
	}

	/**
	 * @param array<string, PostMedias> $attachments
	 *
	 * @return array{type: string, body: string, embed: string, player: ?Player, photos: list<Photo>, link: ?Link}
	 */
	private function buildContent(array $content, string $body, ?array $quoted, array $attachments, string $warning): array
	{
		$photos    = [];
		$players   = [];
		$links     = [];
		$firstType = '';
		$player    = null;
		$hasInline = false;
		$visitor   = (int) $this->session->getLocalUserId();

		foreach ($attachments['visual'] as $media) {
			if ($this->isInBody($body, $media)) {
				$hasInline = true;
			} elseif ($media->type === PostMedia::TYPE_IMAGE) {
				$photos[] = $this->buildPhoto($media);
			} elseif ($media->type === PostMedia::TYPE_HLS || !$this->postMedia->mayEmbedUrl($visitor, (string) $media->url)) {
				// Browsers need JavaScript to play streams, and visitors can disable external media
				$links[] = $this->buildLink($media);
			} else {
				$firstType = $firstType ?: ($media->type === PostMedia::TYPE_AUDIO ? 'audio' : 'video');
				$player ??= $this->buildPlayer($media);
				$players[] = $this->renderer->renderPlayer($media);
			}
		}

		$pages = [];
		foreach ([...$attachments['link'], ...$attachments['additional']] as $media) {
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

		$links = [...$links, ...array_values(array_filter($pages, fn (Link $page): bool => !Item::containsLink($body, $page->url)))];

		// Without the quoted post only its address is left
		if ($quoted === null && $content['quote-uri-id'] && $content['quote-uri-id'] !== $content['uri-id']) {
			$body = BBCode::removeSharedData($body);
			if (Network::isValidHttpUrl($content['quote-uri']) && !Item::containsLink($body, $content['quote-uri'])) {
				$links[] = new Link($content['quote-uri']);
			}
		}

		$html = $this->renderer->renderBody($content['uri-id'], $body, $quoted) . $this->renderer->renderPoll($content);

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
			'player' => $embed !== '' ? $player : null,
			'photos' => $shown,
			'link'   => $link,
		];
	}

	private function isInBody(string $body, PostMedia $media): bool
	{
		return Item::containsLink($body, (string) $media->url, $media->type)
			|| ($media->preview && Item::containsLink($body, (string) $media->preview, $media->type));
	}

	private function buildPhoto(PostMedia $media): Photo
	{
		return new Photo(
			$this->baseUrl . $media->getPhotoPath(),
			(int) $media->width,
			(int) $media->height,
			(string) $media->description,
		);
	}

	private function buildPlayer(PostMedia $media): Player
	{
		return new Player(
			(string) $media->url,
			$media->preview ? $this->baseUrl . $media->getPreviewPath(Proxy::SIZE_MEDIUM) : '',
			(string) $media->name,
			(string) $media->authorName,
		);
	}

	private function buildLink(PostMedia $media): Link
	{
		// Guests don't get the preview image of a link, same as on the regular pages
		$hasImage = $media->preview && $this->session->getLocalUserId();

		return new Link(
			(string) $media->url,
			(string) $media->name,
			(string) $media->description,
			$hasImage ? $this->baseUrl . $media->getPreviewPath(Proxy::SIZE_MEDIUM) : '',
			$media->authorName ?: (string) $media->publisherName,
		);
	}

	private function buildReshare(array $content): Reshare
	{
		return new Reshare(
			new Person(
				$content['author-nick'],
				$content['author-name'],
				$content['author-link'],
				$this->baseUrl . '/photo/contact/' . Proxy::PIXEL_SMALL . '/' . $content['author-id'],
			),
			$this->renderer->getPlink($content) ?: $this->urls->getDisplay($content['guid']),
		);
	}
}
