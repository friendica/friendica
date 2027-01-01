<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\ValueObject\Blog;
use Friendica\Content\ProfileTheme\ValueObject\DateNames;
use Friendica\Content\ProfileTheme\ValueObject\Link;
use Friendica\Content\ProfileTheme\ValueObject\Page;
use Friendica\Content\ProfileTheme\ValueObject\Person;
use Friendica\Content\ProfileTheme\ValueObject\Photo;
use Friendica\Content\ProfileTheme\ValueObject\Post;
use Friendica\Content\ProfileTheme\ValueObject\Reshare;

/**
 * Provides the data of a profile page under the names that Tumblr themes use.
 *
 * @phpstan-type Scope array{variables: array<string, string>, blocks: array<string, bool|list<array>>, date?: \DateTimeInterface}
 */
final readonly class TumblrScopeBuilder
{
	private const PHOTO_SIZES = [100, 250, 400, 500, 540, 640, 700, 1280];

	private const LANGUAGES = ['Chinese', 'Dutch', 'English', 'French', 'German', 'Hindi', 'Indonesian', 'Italian', 'Japanese', 'Korean', 'Polish', 'Portuguese', 'Russian', 'Spanish', 'Turkish'];

	private const APPEARANCE = [
		'TitleFont'       => 'Helvetica Neue, Helvetica, Arial, sans-serif',
		'TitleFontWeight' => 'bold',
		'BackgroundColor' => '#FAFAFA',
		'TitleColor'      => '#444444',
		'AccentColor'     => '#529ECC',
		'AvatarShape'     => 'circle',
	];

	public function __construct(private TumblrHtmlRenderer $htmlRenderer) {}

	/**
	 * @param list<Post> $posts
	 *
	 * @return Scope
	 */
	public function build(Blog $blog, Page $page, array $posts): array
	{
		$isPermalink = $page->type === 'permalink';
		$hasPrevious = $page->previous !== '';
		$hasNext     = $page->next !== '';
		$postTitle   = $isPermalink ? $posts[0]->title : '';
		$postSummary = $isPermalink ? ($postTitle ?: mb_strimwidth($this->toText($posts[0]->body), 0, 100, '…')) : '';

		return $this->scope([
			...self::APPEARANCE,
			'Name'            => $this->escape($blog->name),
			'Title'           => $this->escape($blog->title),
			'Description'     => $blog->description,
			'MetaDescription' => $this->escape($this->toText($blog->description)),
			'BlogURL'         => $this->escape($blog->url),
			'RSS'             => $this->escape($blog->feed),
			'Favicon'         => $this->escape($blog->favicon),
			'PortraitURL'     => $this->escape($blog->avatar),
			'HeaderImage'     => $this->escape($blog->header),
			'PostTitle'       => $this->escape($postTitle),
			'PostSummary'     => $this->escape($postSummary),
			'CurrentPage'     => (string) $page->number,
			'TotalPages'      => (string) $page->total,
			'PreviousPage'    => $this->escape($page->previous),
			'NextPage'        => $this->escape($page->next),
			'PreviousPost'    => $this->escape($page->previous),
			'NextPost'        => $this->escape($page->next),
			'CopyrightYears'  => $this->escape($blog->years),
			// Not part of Tumblr, its blocks only support some languages
			'Language'        => $this->escape($blog->language),
			'PreviousDayPage' => $this->escape($page->day->previous ?? ''),
			'NextDayPage'     => $this->escape($page->day->next ?? ''),
			...$this->personVariables('PostAuthor', new Person($blog->name, $blog->title, $blog->url, $blog->avatar)),
			...$this->tagVariables($page->tag, ''),
			...($page->day !== null ? $this->dateVariables($page->day->date, $page->day->names, '') : []),
		], [
			'Description'     => $blog->description !== '',
			'ShowTitle'       => true,
			'ShowDescription' => true,
			'ShowAvatar'      => true,
			'ShowHeaderImage' => $blog->header !== '',
			'HideHeaderImage' => $blog->header === '',
			// Themes repeat the image when it isn't stretched
			'StretchHeaderImage' => true,
			'HomePage'           => $page->type === 'index' && $page->number === 1,
			'IndexPage'          => !$isPermalink,
			'PermalinkPage'      => $isPermalink,
			'TagPage'            => $page->type === 'tag',
			'DayPage'            => $page->day !== null,
			'DayPagination'      => ($page->day->previous ?? '') !== '' || ($page->day->next ?? '') !== '',
			'PreviousDayPage'    => ($page->day->previous ?? '') !== '',
			'NextDayPage'        => ($page->day->next ?? '') !== '',
			'JumpPagination'     => array_map(fn (array $jump): array => $this->scope([
				'PageNumber' => (string) $jump['number'],
				'URL'        => $this->escape($jump['url']),
			], [
				'CurrentPage' => $jump['number'] === $page->number,
				'JumpPage'    => $jump['number'] !== $page->number,
			]), $page->jumps),
			'Following' => $blog->followed !== [],
			'Followed'  => array_map(fn (Person $contact): array => $this->scope($this->personVariables('Followed', $contact)), $blog->followed),
			...$this->languageBlocks($blog->language),
			'PostTitle'           => $postTitle !== '',
			'PostSummary'         => $postSummary !== '',
			'Pagination'          => !$isPermalink && ($hasPrevious || $hasNext),
			'PreviousPage'        => !$isPermalink && $hasPrevious,
			'NextPage'            => !$isPermalink && $hasNext,
			'PermalinkPagination' => $isPermalink && ($hasPrevious || $hasNext),
			'PreviousPost'        => $isPermalink && $hasPrevious,
			'NextPost'            => $isPermalink && $hasNext,
			'HasPages'            => $blog->pages !== [],
			'Pages'               => array_map(fn (array $link): array => $this->scope([
				'Label' => $this->escape($link['label']),
				'URL'   => $this->escape($link['url']),
			]), $blog->pages),
			'Posts' => $this->buildPosts($posts, $isPermalink),
		], $page->day->date ?? null);
	}

	/**
	 * @param list<Post> $posts
	 *
	 * @return list<Scope>
	 */
	private function buildPosts(array $posts, bool $isPermalink): array
	{
		$scopes  = [];
		$lastDay = '';

		foreach ($posts as $index => $post) {
			$day = $post->created->format('Y-m-d');

			[$variables, $blocks] = $this->buildContent($post);

			$scopes[] = $this->scope([
				'PostType'           => $post->type,
				'PostID'             => (string) $post->id,
				'Permalink'          => $this->escape($post->url),
				'RelativePermalink'  => $this->escape((string) parse_url($post->url, PHP_URL_PATH)),
				'ShortURL'           => $this->escape($post->url),
				'TagsAsClasses'      => $this->buildTagClasses($post),
				'NoteCount'          => (string) $post->reactions,
				'NoteCountWithLabel' => $post->reactions . ($post->reactions === 1 ? ' note' : ' notes'),
				'PostNotes'          => $isPermalink ? $post->notes : '',
				'LikeButton'         => $this->htmlRenderer->renderButton('like_button', '♡', $post->buttons['url'], $post->buttons['like']),
				'ReblogButton'       => $this->htmlRenderer->renderButton('reblog_button', '↻', $post->buttons['url'], $post->buttons['reshare']),
				'ReblogURL'          => $this->escape($post->buttons['url']),
				...$this->dateVariables($post->created, $post->dateNames, $post->relativeDate),
				...$this->reshareVariables($post->reshare),
				...$variables,
			], [
				$post->type           => true,
				'Post' . ($index + 1) => true,
				'Odd'                 => $index % 2 === 0,
				'Even'                => $index % 2 === 1,
				'Date'                => true,
				'NewDayDate'          => $day !== $lastDay,
				'SameDayDate'         => $day === $lastDay,
				'NoteCount'           => $post->reactions > 0,
				'PostNotes'           => $isPermalink && $post->notes !== '',
				'RebloggedFrom'       => $post->reshare !== null,
				'NotReblog'           => $post->reshare === null,
				'Reblogs'             => $post->reshare !== null ? [$this->buildTrail($post->reshare, $post->body)] : [],
				'HasTags'             => $post->tags !== [],
				'Tags'                => array_map(fn (array $tag): array => $this->scope($this->tagVariables($tag['name'], $tag['url'])), $post->tags),
				...$blocks,
			], $post->created);

			$lastDay = $day;
		}

		return $scopes;
	}

	/**
	 * Variables and blocks that depend on the type of the post
	 *
	 * @return array{array<string, string>, array<string, bool|list<Scope>>}
	 */
	private function buildContent(Post $post): array
	{
		$caption = [['Caption' => $post->body], ['Caption' => $post->body !== '']];

		switch ($post->type) {
			case 'photo':
				$photo = $this->buildPhoto($post->photos[0], $post->url);
				return [[...$photo['variables'], ...$caption[0]], [...$photo['blocks'], ...$caption[1]]];

			case 'photoset':
				return [[
					...$caption[0],
					'Photoset'       => $this->htmlRenderer->renderPhotoset($post->photos),
					'PhotoCount'     => (string) count($post->photos),
					'PhotosetLayout' => str_repeat('1', count($post->photos)),
				], [
					...$caption[1],
					'Photos' => array_map(fn (Photo $photo): array => $this->buildPhoto($photo, $post->url), $post->photos),
				]];

			case 'video':
				return [
					[...$caption[0], 'Video' => $post->embed, 'VideoEmbed' => $post->embed, 'VideoThumbnailURL' => $this->escape($post->player->preview)],
					[...$caption[1], 'VideoThumbnail' => $post->player->preview !== '', 'VideoThumbnails' => $post->player->preview !== ''],
				];

			case 'audio':
				return [
					[
						...$caption[0],
						...array_fill_keys(['AudioEmbed', 'AudioPlayer', 'AudioPlayerBlack', 'AudioPlayerGrey', 'AudioPlayerWhite'], $post->embed),
						'RawAudioURL'      => $this->escape($post->player->url),
						'ExternalAudioURL' => $this->escape($post->player->url),
						'AlbumArtURL'      => $this->escape($post->player->preview),
						'TrackName'        => $this->escape($post->player->name),
						'Artist'           => $this->escape($post->player->author),
					], [
						...$caption[1],
						'AudioEmbed'    => true,
						'AudioPlayer'   => true,
						'ExternalAudio' => true,
						'AlbumArt'      => $post->player->preview !== '',
						'TrackName'     => $post->player->name !== '',
						'Artist'        => $post->player->author !== '',
					],
				];

			case 'quote':
				$length = mb_strlen($this->toText($post->body));
				return [[
					'Quote'  => $post->body,
					'Source' => $post->source,
					'Length' => $length < 100 ? 'short' : ($length < 250 ? 'medium' : 'long'),
				], ['Source' => $post->source !== '']];

			case 'link':
				return $this->buildLink($post->link, $post->body);

			default:
				return [['Title' => $this->escape($post->title), 'Body' => $post->body], ['Title' => $post->title !== '']];
		}
	}

	/**
	 * @return array{array<string, string>, array<string, bool>}
	 */
	private function buildLink(Link $link, string $body): array
	{
		$host = preg_replace('/^www\./', '', (string) parse_url($link->url, PHP_URL_HOST));

		return [[
			'URL'         => $this->escape($link->url),
			'Name'        => $this->escape($link->name ?: $link->url),
			'Target'      => '',
			'Host'        => $this->escape($host),
			'Thumbnail'   => $this->escape($link->image),
			'Author'      => $this->escape($link->author),
			'Excerpt'     => $this->escape($link->description),
			'Description' => $body,
		], [
			'Host'        => $link->name !== '' && $host !== '',
			'Thumbnail'   => $link->image !== '',
			'Author'      => $link->author !== '',
			'Excerpt'     => $link->description !== '',
			'Description' => $body !== '',
		]];
	}

	/**
	 * @return Scope
	 */
	private function buildPhoto(Photo $photo, string $postUrl): array
	{
		$variables = [
			'PhotoURL'            => $this->escape($photo->url),
			'PhotoWidth-HighRes'  => (string) ($photo->width ?: ''),
			'PhotoHeight-HighRes' => (string) ($photo->height ?: ''),
			'PhotoAlt'            => $this->escape($photo->alt),
			'Caption'             => $this->escape($photo->alt),
			'LinkURL'             => $this->escape($postUrl),
			'LinkOpenTag'         => '',
			'LinkCloseTag'        => '',
		];

		// The size of remote pictures isn't always known, then the variables stay empty
		foreach ($photo->width > 0 ? self::PHOTO_SIZES : [] as $size) {
			$width = min($size, $photo->width);

			$variables['PhotoWidth-' . $size]  = (string) $width;
			$variables['PhotoHeight-' . $size] = (string) (int) round($photo->height * $width / $photo->width);
		}

		return $this->scope($variables, ['Caption' => $photo->alt !== '', 'HighRes' => $photo->width > 500]);
	}

	/**
	 * @return array<string, string>
	 */
	private function tagVariables(string $name, string $url): array
	{
		return [
			'Tag'          => $this->escape($name),
			'URLSafeTag'   => rawurlencode($name),
			'TagURL'       => $this->escape($url),
			'TagURLChrono' => $this->escape($url),
		];
	}

	private function buildTagClasses(Post $post): string
	{
		$classes = array_map(fn (array $tag): string => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($tag['name'])), '_'), $post->tags);
		if ($post->reshare !== null) {
			$classes[] = 'reblog';
		}

		return implode(' ', array_filter($classes, fn (string $class): bool => $class !== ''));
	}

	/**
	 * @return array<string, string>
	 */
	private function reshareVariables(?Reshare $reshare): array
	{
		if ($reshare === null) {
			return [];
		}

		return [...$this->personVariables('ReblogParent', $reshare->author), ...$this->personVariables('ReblogRoot', $reshare->author)];
	}

	/**
	 * @return array<string, string>
	 */
	private function personVariables(string $prefix, Person $person): array
	{
		return [
			$prefix . 'Name'        => $this->escape($person->name),
			$prefix . 'Title'       => $this->escape($person->title),
			$prefix . 'URL'         => $this->escape($person->url),
			$prefix . 'PortraitURL' => $this->escape($person->avatar),
		];
	}

	/**
	 * Friendica only knows the author of the reshared post, so the trail always has a single entry
	 *
	 * @return Scope
	 */
	private function buildTrail(Reshare $reshare, string $body): array
	{
		return $this->scope([
			'Username'    => $this->escape($reshare->author->name),
			'Title'       => $this->escape($reshare->author->title),
			'Permalink'   => $this->escape($reshare->url),
			'PortraitURL' => $this->escape($reshare->author->avatar),
			'Body'        => $body,
		], ['IsActive' => true, 'IsOriginalEntry' => true, 'HasPermalink' => true, 'HasAvatar' => $reshare->author->avatar !== '']);
	}

	/**
	 * Blocks like "German" and "NotGerman"
	 *
	 * @return array<string, bool>
	 */
	private function languageBlocks(string $code): array
	{
		$current = \Locale::getDisplayLanguage($code, 'en');

		$blocks = [];
		foreach (self::LANGUAGES as $language) {
			$blocks[$language]         = $language === $current;
			$blocks['Not' . $language] = $language !== $current;
		}

		return $blocks;
	}

	/**
	 * @return array<string, string>
	 */
	private function dateVariables(\DateTimeInterface $date, DateNames $names, string $relativeDate): array
	{
		return [
			'DayOfMonth'          => $date->format('j'),
			'DayOfMonthWithZero'  => $date->format('d'),
			'DayOfMonthSuffix'    => $names->suffix,
			'DayOfWeek'           => $this->escape($names->day),
			'ShortDayOfWeek'      => $this->escape($names->shortDay),
			'DayOfWeekNumber'     => $date->format('N'),
			'DayOfYear'           => (string) ((int) $date->format('z') + 1),
			'WeekOfYear'          => (string) (int) $date->format('W'),
			'Month'               => $this->escape($names->month),
			'ShortMonth'          => $this->escape($names->shortMonth),
			'MonthNumber'         => $date->format('n'),
			'MonthNumberWithZero' => $date->format('m'),
			'Year'                => $date->format('Y'),
			'ShortYear'           => $date->format('y'),
			'AmPm'                => $date->format('a'),
			'CapitalAmPm'         => $date->format('A'),
			'12Hour'              => $date->format('g'),
			'12HourWithZero'      => $date->format('h'),
			'24Hour'              => $date->format('G'),
			'24HourWithZero'      => $date->format('H'),
			'Minutes'             => $date->format('i'),
			'Seconds'             => $date->format('s'),
			'Beats'               => $date->format('B'),
			'Timestamp'           => $date->format('U'),
			'TimeAgo'             => $this->escape($relativeDate),
		];
	}

	/**
	 * @param array<string, string>           $variables
	 * @param array<string, bool|list<Scope>> $blocks
	 *
	 * @return Scope
	 */
	private function scope(array $variables, array $blocks = [], ?\DateTimeInterface $date = null): array
	{
		// Names are not case-sensitive
		$scope = ['variables' => array_change_key_case($variables), 'blocks' => array_change_key_case($blocks)];
		if ($date !== null) {
			$scope['date'] = $date;
		}

		return $scope;
	}

	private function escape(string $text): string
	{
		return htmlspecialchars($text, ENT_QUOTES);
	}

	private function toText(string $html): string
	{
		// Spoilers and sensitive content must not be part of a summary
		$html = preg_replace('~</summary>.*</details>~is', '</summary></details>', $html);

		return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
	}
}
