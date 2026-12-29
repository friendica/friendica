<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

/**
 * Provides the data of a profile page under the names that Tumblr themes use.
 *
 * "description", "body", "source", "embed" and "notes" have to be sanitized HTML, everything else is plain text.
 * On a permalink page "previous" and "next" are the URLs of the newer and the older post.
 *
 * @phpstan-type Scope   array{variables: array<string, string>, blocks: array<string, bool|list<array>>, date?: \DateTimeInterface}
 * @phpstan-type DateNames array{day: string, short_day: string, month: string, short_month: string, suffix: string}
 * @phpstan-type Media   array{url: string, preview: string, name: string, author: string}
 * @phpstan-type Blog    array{name: string, title: string, description: string, url: string, feed: string, favicon: string, avatar: string, header: string, pages: list<array{label: string, url: string}>, years: string, language: string, followed: list<Person>}
 * @phpstan-type Page    array{type: string, number: int, total: int, previous: string, next: string, jumps: list<array{number: int, url: string}>, tag: string, day: ?array{date: \DateTimeInterface, names: DateNames, previous: string, next: string}}
 * @phpstan-type Photo   array{url: string, width: int, height: int, alt: string}
 * @phpstan-type Link    array{url: string, name: string, description: string, image: string, author: string}
 * @phpstan-type Person  array{name: string, title: string, url: string, avatar: string}
 * @phpstan-type Reshare array{name: string, title: string, url: string, avatar: string, post: string}
 * @phpstan-type Post    array{type: string, id: int, url: string, created: \DateTimeInterface, relative_date: string, date_names: DateNames, title: string, body: string, source: string, embed: string, media: ?Media, photos: list<Photo>, link: ?Link, reshare: ?Reshare, tags: list<array{name: string, url: string}>, reactions: int, buttons: array{url: string, like: string, reshare: string}, notes: string}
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

	/**
	 * @param Blog       $blog
	 * @param Page       $page
	 * @param list<Post> $posts
	 *
	 * @return Scope
	 */
	public function build(array $blog, array $page, array $posts): array
	{
		$isPermalink = $page['type'] === 'permalink';
		$hasPrevious = $page['previous'] !== '';
		$hasNext     = $page['next'] !== '';
		$postTitle   = $isPermalink ? $posts[0]['title'] : '';
		$postSummary = $isPermalink ? ($postTitle ?: mb_strimwidth($this->toText($posts[0]['body']), 0, 100, '…')) : '';

		return $this->scope([
			...self::APPEARANCE,
			'Name'            => $this->escape($blog['name']),
			'Title'           => $this->escape($blog['title']),
			'Description'     => $blog['description'],
			'MetaDescription' => $this->escape($this->toText($blog['description'])),
			'BlogURL'         => $this->escape($blog['url']),
			'RSS'             => $this->escape($blog['feed']),
			'Favicon'         => $this->escape($blog['favicon']),
			'PortraitURL'     => $this->escape($blog['avatar']),
			'HeaderImage'     => $this->escape($blog['header']),
			'PostTitle'       => $this->escape($postTitle),
			'PostSummary'     => $this->escape($postSummary),
			'CurrentPage'     => (string) $page['number'],
			'TotalPages'      => (string) $page['total'],
			'PreviousPage'    => $this->escape($page['previous']),
			'NextPage'        => $this->escape($page['next']),
			'PreviousPost'    => $this->escape($page['previous']),
			'NextPost'        => $this->escape($page['next']),
			'CopyrightYears'  => $this->escape($blog['years']),
			'PreviousDayPage' => $this->escape($page['day']['previous'] ?? ''),
			'NextDayPage'     => $this->escape($page['day']['next'] ?? ''),
			...$this->personVariables('PostAuthor', ['name' => $blog['name'], 'title' => $blog['title'], 'url' => $blog['url'], 'avatar' => $blog['avatar']]),
			...$this->tagVariables($page['tag'], ''),
			...($page['day'] !== null ? $this->dateVariables($page['day']['date'], $page['day']['names'], '') : []),
		], [
			'Description'     => $blog['description'] !== '',
			'ShowTitle'       => true,
			'ShowDescription' => true,
			'ShowAvatar'      => true,
			'ShowHeaderImage' => $blog['header'] !== '',
			'HideHeaderImage' => $blog['header'] === '',
			// Themes repeat the image when it isn't stretched
			'StretchHeaderImage' => true,
			'HomePage'           => $page['type'] === 'index' && $page['number'] === 1,
			'IndexPage'          => !$isPermalink,
			'PermalinkPage'      => $isPermalink,
			'TagPage'            => $page['type'] === 'tag',
			'DayPage'            => $page['day'] !== null,
			'DayPagination'      => ($page['day']['previous'] ?? '') !== '' || ($page['day']['next'] ?? '') !== '',
			'PreviousDayPage'    => ($page['day']['previous'] ?? '') !== '',
			'NextDayPage'        => ($page['day']['next'] ?? '') !== '',
			'JumpPagination'     => array_map(fn (array $jump): array => $this->scope([
				'PageNumber' => (string) $jump['number'],
				'URL'        => $this->escape($jump['url']),
			], [
				'CurrentPage' => $jump['number'] === $page['number'],
				'JumpPage'    => $jump['number'] !== $page['number'],
			]), $page['jumps']),
			'Following' => $blog['followed'] !== [],
			'Followed'  => array_map(fn (array $contact): array => $this->scope($this->personVariables('Followed', $contact)), $blog['followed']),
			...$this->languageBlocks($blog['language']),
			'PostTitle'           => $postTitle !== '',
			'PostSummary'         => $postSummary !== '',
			'Pagination'          => !$isPermalink && ($hasPrevious || $hasNext),
			'PreviousPage'        => !$isPermalink && $hasPrevious,
			'NextPage'            => !$isPermalink && $hasNext,
			'PermalinkPagination' => $isPermalink && ($hasPrevious || $hasNext),
			'PreviousPost'        => $isPermalink && $hasPrevious,
			'NextPost'            => $isPermalink && $hasNext,
			'HasPages'            => $blog['pages'] !== [],
			'Pages'               => array_map(fn (array $link): array => $this->scope([
				'Label' => $this->escape($link['label']),
				'URL'   => $this->escape($link['url']),
			]), $blog['pages']),
			'Posts' => $this->buildPosts($posts, $isPermalink),
		], $page['day']['date'] ?? null);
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
			$day = $post['created']->format('Y-m-d');

			[$variables, $blocks] = $this->buildContent($post);

			$scopes[] = $this->scope([
				'PostType'           => $post['type'],
				'PostID'             => (string) $post['id'],
				'Permalink'          => $this->escape($post['url']),
				'RelativePermalink'  => $this->escape((string) parse_url($post['url'], PHP_URL_PATH)),
				'ShortURL'           => $this->escape($post['url']),
				'TagsAsClasses'      => $this->buildTagClasses($post),
				'NoteCount'          => (string) $post['reactions'],
				'NoteCountWithLabel' => $post['reactions'] . ($post['reactions'] === 1 ? ' note' : ' notes'),
				'PostNotes'          => $isPermalink ? $post['notes'] : '',
				'LikeButton'         => $this->buildButton('like_button', '&#9825;', $post['buttons']['url'], $post['buttons']['like']),
				'ReblogButton'       => $this->buildButton('reblog_button', '&#8635;', $post['buttons']['url'], $post['buttons']['reshare']),
				'ReblogURL'          => $this->escape($post['buttons']['url']),
				...$this->dateVariables($post['created'], $post['date_names'], $post['relative_date']),
				...$this->reshareVariables($post['reshare']),
				...$variables,
			], [
				$post['type']         => true,
				'Post' . ($index + 1) => true,
				'Odd'                 => $index % 2 === 0,
				'Even'                => $index % 2 === 1,
				'Date'                => true,
				'NewDayDate'          => $day !== $lastDay,
				'SameDayDate'         => $day === $lastDay,
				'NoteCount'           => $post['reactions'] > 0,
				'PostNotes'           => $isPermalink && $post['notes'] !== '',
				'RebloggedFrom'       => $post['reshare'] !== null,
				'NotReblog'           => $post['reshare'] === null,
				'Reblogs'             => $post['reshare'] !== null ? [$this->buildTrail($post['reshare'], $post['body'])] : [],
				'HasTags'             => $post['tags'] !== [],
				'Tags'                => array_map(fn (array $tag): array => $this->scope($this->tagVariables($tag['name'], $tag['url'])), $post['tags']),
				...$blocks,
			], $post['created']);

			$lastDay = $day;
		}

		return $scopes;
	}

	/**
	 * Variables and blocks that depend on the type of the post
	 *
	 * @param Post $post
	 *
	 * @return array{array<string, string>, array<string, bool|list<Scope>>}
	 */
	private function buildContent(array $post): array
	{
		$caption = [['Caption' => $post['body']], ['Caption' => $post['body'] !== '']];

		switch ($post['type']) {
			case 'photo':
				$photo = $this->buildPhoto($post['photos'][0], $post['url']);
				return [[...$photo['variables'], ...$caption[0]], [...$photo['blocks'], ...$caption[1]]];

			case 'photoset':
				return [[
					...$caption[0],
					'Photoset'       => $this->buildPhotoset($post['photos']),
					'PhotoCount'     => (string) count($post['photos']),
					'PhotosetLayout' => str_repeat('1', count($post['photos'])),
				], [
					...$caption[1],
					'Photos' => array_map(fn (array $photo): array => $this->buildPhoto($photo, $post['url']), $post['photos']),
				]];

			case 'video':
				return [
					[...$caption[0], 'Video' => $post['embed'], 'VideoEmbed' => $post['embed'], 'VideoThumbnailURL' => $this->escape($post['media']['preview'])],
					[...$caption[1], 'VideoThumbnail' => $post['media']['preview'] !== '', 'VideoThumbnails' => $post['media']['preview'] !== ''],
				];

			case 'audio':
				return [
					[
						...$caption[0],
						...array_fill_keys(['AudioEmbed', 'AudioPlayer', 'AudioPlayerBlack', 'AudioPlayerGrey', 'AudioPlayerWhite'], $post['embed']),
						'RawAudioURL'      => $this->escape($post['media']['url']),
						'ExternalAudioURL' => $this->escape($post['media']['url']),
						'AlbumArtURL'      => $this->escape($post['media']['preview']),
						'TrackName'        => $this->escape($post['media']['name']),
						'Artist'           => $this->escape($post['media']['author']),
					], [
						...$caption[1],
						'AudioEmbed'    => true,
						'AudioPlayer'   => true,
						'ExternalAudio' => true,
						'AlbumArt'      => $post['media']['preview'] !== '',
						'TrackName'     => $post['media']['name'] !== '',
						'Artist'        => $post['media']['author'] !== '',
					],
				];

			case 'quote':
				$length = mb_strlen($this->toText($post['body']));
				return [[
					'Quote'  => $post['body'],
					'Source' => $post['source'],
					'Length' => $length < 100 ? 'short' : ($length < 250 ? 'medium' : 'long'),
				], ['Source' => $post['source'] !== '']];

			case 'link':
				return $this->buildLink($post['link'], $post['body']);

			default:
				return [['Title' => $this->escape($post['title']), 'Body' => $post['body']], ['Title' => $post['title'] !== '']];
		}
	}

	/**
	 * @param Link $link
	 *
	 * @return array{array<string, string>, array<string, bool>}
	 */
	private function buildLink(array $link, string $body): array
	{
		$host = preg_replace('/^www\./', '', (string) parse_url($link['url'], PHP_URL_HOST));

		return [[
			'URL'         => $this->escape($link['url']),
			'Name'        => $this->escape($link['name'] ?: $link['url']),
			'Target'      => '',
			'Host'        => $this->escape($host),
			'Thumbnail'   => $this->escape($link['image']),
			'Author'      => $this->escape($link['author']),
			'Excerpt'     => $this->escape($link['description']),
			'Description' => $body,
		], [
			'Host'        => $link['name'] !== '' && $host !== '',
			'Thumbnail'   => $link['image'] !== '',
			'Author'      => $link['author'] !== '',
			'Excerpt'     => $link['description'] !== '',
			'Description' => $body !== '',
		]];
	}

	/**
	 * @param Photo $photo
	 *
	 * @return Scope
	 */
	private function buildPhoto(array $photo, string $postUrl): array
	{
		$variables = [
			'PhotoURL'            => $this->escape($photo['url']),
			'PhotoWidth-HighRes'  => (string) ($photo['width'] ?: ''),
			'PhotoHeight-HighRes' => (string) ($photo['height'] ?: ''),
			'PhotoAlt'            => $this->escape($photo['alt']),
			'Caption'             => $this->escape($photo['alt']),
			'LinkURL'             => $this->escape($postUrl),
			'LinkOpenTag'         => '',
			'LinkCloseTag'        => '',
		];

		// The size of remote pictures isn't always known, then the variables stay empty
		foreach ($photo['width'] > 0 ? self::PHOTO_SIZES : [] as $size) {
			$width = min($size, $photo['width']);

			$variables['PhotoWidth-' . $size]  = (string) $width;
			$variables['PhotoHeight-' . $size] = (string) (int) round($photo['height'] * $width / $photo['width']);
		}

		return $this->scope($variables, ['Caption' => $photo['alt'] !== '', 'HighRes' => $photo['width'] > 500]);
	}

	/**
	 * @param list<Photo> $photos
	 */
	private function buildPhotoset(array $photos): string
	{
		$html = '';
		foreach ($photos as $photo) {
			$html .= '<img src="' . $this->escape($photo['url']) . '" alt="' . $this->escape($photo['alt']) . '" style="max-width: 100%">';
		}

		return '<div class="html_photoset">' . $html . '</div>';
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

	/**
	 * @param Post $post
	 */
	private function buildTagClasses(array $post): string
	{
		$classes = array_map(fn (array $tag): string => trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($tag['name'])), '_'), $post['tags']);
		if ($post['reshare'] !== null) {
			$classes[] = 'reblog';
		}

		return implode(' ', array_filter($classes, fn (string $class): bool => $class !== ''));
	}

	/**
	 * @param ?Reshare $reshare
	 *
	 * @return array<string, string>
	 */
	private function reshareVariables(?array $reshare): array
	{
		if ($reshare === null) {
			return [];
		}

		return [...$this->personVariables('ReblogParent', $reshare), ...$this->personVariables('ReblogRoot', $reshare)];
	}

	/**
	 * @param Person $person
	 *
	 * @return array<string, string>
	 */
	private function personVariables(string $prefix, array $person): array
	{
		return [
			$prefix . 'Name'        => $this->escape($person['name']),
			$prefix . 'Title'       => $this->escape($person['title']),
			$prefix . 'URL'         => $this->escape($person['url']),
			$prefix . 'PortraitURL' => $this->escape($person['avatar']),
		];
	}

	/**
	 * Friendica only knows the author of the reshared post, so the trail always has a single entry
	 *
	 * @param Reshare $reshare
	 *
	 * @return Scope
	 */
	private function buildTrail(array $reshare, string $body): array
	{
		return $this->scope([
			'Username'    => $this->escape($reshare['name']),
			'Title'       => $this->escape($reshare['title']),
			'Permalink'   => $this->escape($reshare['post']),
			'PortraitURL' => $this->escape($reshare['avatar']),
			'Body'        => $body,
		], ['IsActive' => true, 'IsOriginalEntry' => true, 'HasPermalink' => true, 'HasAvatar' => $reshare['avatar'] !== '']);
	}

	/**
	 * Themes can't use scripts, so the button leads to the page where the visitor can interact with the post
	 */
	private function buildButton(string $class, string $symbol, string $url, string $label): string
	{
		return '<a class="' . $class . '" href="' . $this->escape($url) . '" title="' . $this->escape($label) . '" aria-label="' . $this->escape($label) . '">' . $symbol . '</a>';
	}

	/**
	 * Blocks like "German" and "NotGerman"
	 *
	 * @return array<string, bool>
	 */
	private function languageBlocks(string $current): array
	{
		$blocks = [];
		foreach (self::LANGUAGES as $language) {
			$blocks[$language]         = $language === $current;
			$blocks['Not' . $language] = $language !== $current;
		}

		return $blocks;
	}

	/**
	 * @param DateNames $names
	 *
	 * @return array<string, string>
	 */
	private function dateVariables(\DateTimeInterface $date, array $names, string $relativeDate): array
	{
		return [
			'DayOfMonth'          => $date->format('j'),
			'DayOfMonthWithZero'  => $date->format('d'),
			'DayOfMonthSuffix'    => $names['suffix'],
			'DayOfWeek'           => $this->escape($names['day']),
			'ShortDayOfWeek'      => $this->escape($names['short_day']),
			'DayOfWeekNumber'     => $date->format('N'),
			'DayOfYear'           => (string) ((int) $date->format('z') + 1),
			'WeekOfYear'          => (string) (int) $date->format('W'),
			'Month'               => $this->escape($names['month']),
			'ShortMonth'          => $this->escape($names['short_month']),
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
