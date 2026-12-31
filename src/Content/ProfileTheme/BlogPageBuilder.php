<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Repository\PostMedia;
use Friendica\Content\ProfileTheme\Repository\BlogPosts;
use Friendica\Content\ProfileTheme\ValueObject\Day;
use Friendica\Content\ProfileTheme\ValueObject\Page;
use Friendica\Content\ProfileTheme\ValueObject\Post;
use Friendica\Content\Text\BBCode;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Protocol\Activity;

/**
 * Collects the posts for the pages of a blog.
 */
final readonly class BlogPageBuilder
{
	/** Highest distance between the current page and the pages that are directly linked */
	private const MAX_JUMP = 10;

	public function __construct(
		private BlogPosts $blogPosts,
		private PostMedia $postMedia,
		private ThemePostBuilder $postBuilder,
		private ThemeUrls $urls,
		private IHandleUserSessions $session,
	) {}

	/**
	 * @param array  $owner     Result of User::getOwnerDataByNick()
	 * @param string $tag       Only posts with this hashtag, empty for all posts
	 * @param bool   $withTotal The number of pages and the links to them are only provided when this is set, because counting all posts is slow
	 *
	 * @return array{page: Page, posts: list<Post>}
	 */
	public function buildIndex(array $owner, int $page, int $itemsPerPage, string $tag = '', bool $withTotal = false): array
	{
		if ($tag === '') {
			return $this->buildList($owner, 'index', $this->urls->getHome($owner['nickname']), [], $page, $itemsPerPage, $withTotal);
		}

		return $this->buildList($owner, 'tag', $this->urls->getTag($owner['nickname'], $tag), $this->blogPosts->createTagFilter($owner['uid'], $tag), $page, $itemsPerPage, $withTotal, $tag);
	}

	/**
	 * @param array  $owner     Result of User::getOwnerDataByNick()
	 * @param string $date      The day, for example "2026-12-28"
	 * @param bool   $withTotal See buildIndex()
	 *
	 * @return array{page: Page, posts: list<Post>}
	 */
	public function buildDay(array $owner, string $date, int $page, int $itemsPerPage, bool $withTotal = false): array
	{
		$day   = new \DateTimeImmutable($date, $this->postBuilder->getTimezone($owner));
		$utc   = new \DateTimeZone('UTC');
		$first = $day->setTime(0, 0)->setTimezone($utc)->format('Y-m-d H:i:s');
		$last  = $day->setTime(23, 59, 59)->setTimezone($utc)->format('Y-m-d H:i:s');

		$older = $this->blogPosts->selectOlder($owner['uid'], $first);
		$newer = $this->blogPosts->selectNewer($owner['uid'], $last);

		$displayed = new Day(
			$day,
			$this->postBuilder->getDateNames($day),
			$older !== null ? $this->urls->getDay($owner['nickname'], (new \DateTimeImmutable($older['received'], $utc))->setTimezone($day->getTimezone())) : '',
			$newer !== null ? $this->urls->getDay($owner['nickname'], (new \DateTimeImmutable($newer['received'], $utc))->setTimezone($day->getTimezone())) : '',
		);

		return $this->buildList($owner, 'day', $this->urls->getDay($owner['nickname'], $day), $this->blogPosts->createPeriodFilter($first, $last), $page, $itemsPerPage, $withTotal, '', $displayed);
	}

	/**
	 * @param array $owner Result of User::getOwnerDataByNick()
	 *
	 * @return ?array{page: Page, posts: list<Post>} null if the post doesn't exist or isn't public
	 */
	public function buildPermalink(array $owner, string $guid): ?array
	{
		$entry = $this->blogPosts->selectByGuid($owner['uid'], $guid);
		$posts = $entry !== null ? $this->buildPosts($owner, [$entry], true) : [];
		if ($posts === []) {
			return null;
		}

		$newer = $this->blogPosts->selectNewer($owner['uid'], $entry['received'], $entry['uri-id']);
		$older = $this->blogPosts->selectOlder($owner['uid'], $entry['received'], $entry['uri-id']);

		return [
			'page' => new Page(
				type: 'permalink',
				number: 1,
				total: 1,
				previous: $newer !== null ? $this->urls->getPost($owner['nickname'], $newer['guid']) : '',
				next: $older !== null ? $this->urls->getPost($owner['nickname'], $older['guid']) : '',
				isIndexable: !$this->blogPosts->hasUnsearchableAuthor($posts[0]->authorIds),
			),
			'posts' => $posts,
		];
	}

	/**
	 * @param string $url    URL of the first page
	 * @param array  $filter See BlogPosts::select()
	 *
	 * @return array{page: Page, posts: list<Post>}
	 */
	private function buildList(array $owner, string $type, string $url, array $filter, int $page, int $itemsPerPage, bool $withTotal, string $tag = '', ?Day $day = null): array
	{
		// One more post is fetched to know if there is a next page
		$entries = $this->blogPosts->select($owner['uid'], ($page - 1) * $itemsPerPage, $itemsPerPage + 1, $filter);
		$hasNext = count($entries) > $itemsPerPage;
		$total   = $hasNext && $withTotal ? (int) ceil($this->blogPosts->count($owner['uid'], $filter) / $itemsPerPage) : $page;

		$jumps = [];
		if ($withTotal) {
			foreach (range(max(1, $page - self::MAX_JUMP), max($page, min($total, $page + self::MAX_JUMP))) as $number) {
				$jumps[] = ['number' => $number, 'url' => $this->urls->getPage($url, $number)];
			}
		}

		return [
			'page' => new Page(
				type: $type,
				number: $page,
				total: $total,
				previous: $page > 1 ? $this->urls->getPage($url, $page - 1) : '',
				next: $hasNext ? $this->urls->getPage($url, $page + 1) : '',
				jumps: $jumps,
				tag: $tag,
				day: $day,
			),
			'posts' => $this->buildPosts($owner, array_slice($entries, 0, $itemsPerPage), false),
		];
	}

	/**
	 * @param array[] $entries
	 *
	 * @return list<Post>
	 */
	private function buildPosts(array $owner, array $entries, bool $withNotes): array
	{
		$contents    = $this->resolveReshares($entries);
		$quoted      = $this->blogPosts->selectPublic(array_values(array_unique(array_filter(array_map($this->getQuoteId(...), $contents)))));
		$attachments = $this->selectAttachments([...$contents, ...$quoted]);
		$quoted      = $this->addHiddenMedia($quoted, $attachments);

		// A quote without own content is a reshare
		foreach ($contents as $index => $content) {
			$quoteId = $this->getQuoteId($content);
			if ($quoteId === 0 || $this->hasOwnContent($content, $attachments[$content['uri-id']])) {
				continue;
			}

			if (isset($quoted[$quoteId])) {
				$contents[$index] = ['quote-uri-id' => null] + $quoted[$quoteId];
			} else {
				unset($contents[$index]);
			}
		}

		$uriIds    = array_values(array_unique(array_column($contents, 'uri-id')));
		$tags      = $this->blogPosts->selectHashtags($uriIds);
		$reactions = $this->blogPosts->countReactions($uriIds);

		$posts = [];
		foreach ($contents as $index => $content) {
			$uriId = $content['uri-id'];
			$notes = $withNotes ? $this->blogPosts->selectNotes($owner['uid'], $uriId) : ['notes' => [], 'isComplete' => true];

			$posts[] = $this->postBuilder->build(
				$owner,
				$entries[$index],
				$content,
				$quoted[$this->getQuoteId($content)] ?? null,
				$attachments[$uriId],
				$tags[$uriId]      ?? [],
				$reactions[$uriId] ?? 0,
				$this->addHiddenMedia($notes['notes'], $this->selectAttachments($notes['notes'])),
				$notes['isComplete'],
			);
		}

		return $posts;
	}

	/**
	 * Checks if a quote contains more than the quoted post
	 *
	 * @param array<string, PostMedias> $attachments
	 */
	private function hasOwnContent(array $content, array $attachments): bool
	{
		return $content['title']
			|| $content['content-warning']
			|| $content['sensitive']
			|| $content['question-id']
			|| count($attachments['visual']) + count($attachments['hidden']) + count($attachments['additional']) > 0
			|| BBCode::removeSharedData((string) $content['body']) !== '';
	}

	/**
	 * @param array[] $posts
	 *
	 * @return array<int, array<string, PostMedias>> Result of PostMedia::splitMedia() with the uri-id as key
	 */
	private function selectAttachments(array $posts): array
	{
		$isLocal = (bool) $this->session->getLocalUserId();
		$uriIds  = array_column(array_filter($posts, fn (array $post): bool => (bool) $post['has-media']), 'uri-id');
		$media   = $this->postMedia->selectByUriIds(array_values(array_unique($uriIds)));

		$attachments = [];
		foreach ($posts as $post) {
			$attachments[$post['uri-id']] ??= $this->postMedia->splitMedia(new PostMedias($media[$post['uri-id']] ?? []), [], $isLocal);
		}

		return $attachments;
	}

	/**
	 * @param array[]                               $posts
	 * @param array<int, array<string, PostMedias>> $attachments
	 *
	 * @return array[] The posts with the media that the visitor must not see in "hidden-media"
	 */
	private function addHiddenMedia(array $posts, array $attachments): array
	{
		return array_map(fn (array $post): array => $post + ['hidden-media' => $attachments[$post['uri-id']]['hidden']], $posts);
	}

	/**
	 * Replaces reshare activities with the reshared posts
	 *
	 * @param array[] $entries
	 *
	 * @return array<int, array> Same keys as the entries, reshares of posts that aren't available are missing
	 */
	private function resolveReshares(array $entries): array
	{
		$reshares = array_filter($entries, fn (array $entry): bool => $entry['verb'] === Activity::ANNOUNCE);
		$reshared = $this->blogPosts->selectPublic(array_values(array_unique(array_column($reshares, 'thr-parent-id'))));

		$contents = [];
		foreach ($entries as $index => $entry) {
			$content = isset($reshares[$index]) ? $reshared[$entry['thr-parent-id']] ?? null : $entry;
			if ($content !== null) {
				$contents[$index] = $content;
			}
		}

		return $contents;
	}

	/**
	 * @return int The uri-id of the quoted post, 0 if the post isn't a quote
	 */
	private function getQuoteId(array $content): int
	{
		return $content['quote-uri-id'] !== $content['uri-id'] ? (int) $content['quote-uri-id'] : 0;
	}
}
