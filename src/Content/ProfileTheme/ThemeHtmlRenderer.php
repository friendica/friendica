<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\App\BaseURL;
use Friendica\Content\Item as ContentItem;
use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\Post\PollRenderer;
use Friendica\Content\ProfileTheme\ValueObject\Link;
use Friendica\Content\ProfileTheme\ValueObject\Photo;
use Friendica\Content\Text\BBCode;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Model\Post\Media;
use Friendica\Protocol\Activity;
use Friendica\Util\EmojiReaction;
use Friendica\Util\Network;
use Friendica\Util\Proxy;

/**
 * Renders the HTML of posts for the use in a theme.
 *
 * The HTML has to work without JavaScript.
 */
readonly class ThemeHtmlRenderer
{
	/** Placeholder for the author in translated texts */
	private const AUTHOR = "\0";

	public function __construct(
		private ContentItem $contentItem,
		private PollRenderer $pollRenderer,
		private BaseURL $baseUrl,
		private L10n $l10n,
	) {}

	/**
	 * Removes everything from the body that is displayed as media of the post
	 *
	 * @param PostMedias $hidden Media that must not be displayed
	 */
	public function cleanBody(string $body, PostMedias $hidden): string
	{
		$body = Media::removeFromEndOfBody(BBCode::removeAttachment($body));

		return trim($this->removeMedia(Media::replaceImage($body), $hidden));
	}

	private function removeMedia(string $body, PostMedias $medias): string
	{
		foreach ($medias as $media) {
			$url = (string) $media->url;
			if ($media->type === PostMedia::TYPE_IMAGE) {
				$body = Media::removeImagesByUrl(array_filter([$url, (string) $media->preview]), $body);
			} else {
				$body = str_ireplace(['[video]' . $url . '[/video]', '[audio]' . $url . '[/audio]'], '', $body);
			}
		}

		return $body;
	}

	/**
	 * @param ?array $quoted Quoted post with "hidden-media"
	 */
	public function renderBody(int $uriId, string $body, ?array $quoted = null): string
	{
		if ($quoted !== null) {
			// Hidden media is removed at the end, because the attachments can contain it as well
			$quoted['body'] = Media::addAttachmentsToBody($quoted['uri-id'], (string) $quoted['body']);
			$quoted['body'] = $this->removeMedia(Media::replaceImage($quoted['body']), $quoted['hidden-media']);

			$body = BBCode::removeSharedData($body) . "\n" . $this->contentItem->createSharedBlockByArray($quoted, false, true);
		}

		return BBCode::convertForUriId($uriId, $body);
	}

	/**
	 * @return string HTML of the poll with the results as guests see them, empty if the post has no poll
	 */
	public function renderPoll(array $post): string
	{
		return $this->pollRenderer->render($post, 0);
	}

	/**
	 * Adds media that can't be provided separately to the theme
	 *
	 * @param list<Photo>  $photos
	 * @param list<string> $players
	 * @param list<Link>   $links
	 * @param string       $warning When set, the content is hidden behind this text
	 * @param string       $hint    HTML that is displayed below the content
	 */
	public function renderContent(string $html, array $photos, array $players, array $links, string $warning = '', string $hint = ''): string
	{
		if ($photos === [] && $players === [] && $links === [] && $warning === '' && $hint === '') {
			return $html;
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('profile_theme/content.tpl'), [
			'$html'    => $html,
			'$photos'  => $photos,
			'$players' => $players,
			'$links'   => $links,
			'$warning' => $warning,
			'$hint'    => $hint,
		]);
	}

	/**
	 * @return string Address of the original post, empty if there is none
	 */
	public function getPlink(array $post): string
	{
		return Network::isValidHttpUrl((string) $post['plink']) ? $post['plink'] : '';
	}

	/**
	 * @return string HTML of the text that explains why media of the post is missing
	 */
	public function getHiddenMediaHint(array $post): string
	{
		$plink = $this->getPlink($post);
		if ($plink === '' || $this->baseUrl->isLocalUrl($plink)) {
			return $this->l10n->t('The media in this post is not displayed to visitors. To view it, please log in.');
		}

		return $this->l10n->t('The media in this post is not displayed to visitors. To view it, please go to the <a href="%s">original post</a>.', htmlspecialchars($plink, ENT_QUOTES));
	}

	public function renderPlayer(PostMedia $media): string
	{
		$name = $media->name ?: (string) $media->url;

		if ($media->type === PostMedia::TYPE_AUDIO) {
			return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/audio.tpl'), [
				'$audio' => ['src' => (string) $media->url, 'name' => $name],
			]);
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('content/video.tpl'), [
			'$delete_url' => '',
			'$video'      => [
				'id'          => $media->id,
				'src'         => (string) $media->url,
				'name'        => $name,
				'preview'     => $media->preview ? $this->baseUrl . $media->getPreviewPath(Proxy::SIZE_MEDIUM) : '',
				'mime'        => (string) $media->mimetype,
				'width'       => '100%',
				'height'      => 'auto',
				'style'       => '',
				'description' => $media->description,
			],
		]);
	}

	/**
	 * Uses the same HTML structure as Tumblr, because themes contain styles for it
	 *
	 * @param array[] $notes   Comments, likes, reactions and reshares with "hidden-media"
	 * @param string  $moreUrl Address of the page with all notes, empty if the list is complete
	 */
	public function renderNotes(array $notes, \DateTimeZone $timezone, string $moreUrl = ''): string
	{
		if ($notes === []) {
			return '';
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('profile_theme/notes.tpl'), [
			'$notes'     => array_map(fn (array $note): array => $this->buildNote($note, $timezone), $notes),
			'$more'      => $moreUrl,
			'$l10n_more' => $this->l10n->t('show more'),
		]);
	}

	/**
	 * @return array<string, string>
	 */
	private function buildNote(array $note, \DateTimeZone $timezone): array
	{
		$body = (string) $note['body'];
		$data = [
			'name'   => $note['author-name'],
			'url'    => $note['author-link'],
			'avatar' => $this->baseUrl . '/photo/contact/' . Proxy::PIXEL_MICRO . '/' . $note['author-id'],
		];

		if ($note['verb'] === Activity::ANNOUNCE) {
			return $data + ['type' => 'reblog'] + $this->splitAction($this->l10n->tt('%2$s reshared this.', '%2$s reshared this.', 1, self::AUTHOR));
		}

		if (in_array($note['verb'], [Activity::LIKE, Activity::EMOJIREACT], true)) {
			// Likes can contain an emoji as well
			$action = EmojiReaction::isReaction($body) ? self::AUTHOR . ' ' . $body : $this->l10n->tt('%2$s likes this.', '%2$s like this.', 1, self::AUTHOR);

			return $data + ['type' => 'like'] + $this->splitAction($action);
		}

		$html = $this->renderBody($note['uri-id'], $this->removeMedia($body, $note['hidden-media']));
		$hint = count($note['hidden-media']) > 0 ? $this->getHiddenMediaHint($note) : '';

		$created = (new \DateTimeImmutable($note['created'], new \DateTimeZone('UTC')))->setTimezone($timezone);

		return $data + [
			'type'    => 'reply',
			'before'  => '',
			'after'   => '',
			'created' => $this->l10n->formatDateTimeBySkeleton($created, 'yMMMdjm'),
			'warning' => $this->getWarning($note),
			'html'    => $this->renderContent($html, [], [], [], '', $hint),
		];
	}

	/**
	 * The template inserts the link to the author, its position depends on the language
	 *
	 * @return array{before: string, after: string}
	 */
	private function splitAction(string $action): array
	{
		[$before, $after] = explode(self::AUTHOR, $action, 2) + ['', ''];

		return ['before' => $before, 'after' => $after];
	}

	/**
	 * @return string Text that is displayed instead of sensitive content, empty if the content can be displayed
	 */
	public function getWarning(array $post): string
	{
		if ($post['content-warning']) {
			return $post['content-warning'];
		}

		return $post['sensitive'] ? $this->l10n->t('Sensitive content') : '';
	}
}
