<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\App\BaseURL;
use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\Post\Repository\PostMedia as PostMediaRepository;
use Friendica\Content\ProfileTheme\BlogPageBuilder;
use Friendica\Content\ProfileTheme\Repository\BlogPosts;
use Friendica\Content\ProfileTheme\ThemeHtmlRenderer;
use Friendica\Content\ProfileTheme\ThemePostBuilder;
use Friendica\Content\ProfileTheme\ThemeUrls;
use Friendica\Content\ProfileTheme\ValueObject\Page;
use Friendica\Content\ProfileTheme\ValueObject\Person;
use Friendica\Content\ProfileTheme\ValueObject\Reshare;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\Database;
use Friendica\Network\Entity\MimeType;
use Friendica\Protocol\Activity;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BlogPageBuilderTest extends TestCase
{
	private const OWNER = ['uid' => 42, 'nickname' => 'jane', 'timezone' => 'Europe/Berlin'];

	/** @var array<string, array> Conditions of the queries, the key is the name of the view */
	private array $conditions = [];

	/** @var list<int[]> The uri-ids of the queries for media */
	private array $mediaQueries = [];

	private bool $mayEmbed = true;

	private static function post(int $uriId, array $fields = []): array
	{
		return array_merge([
			'uri-id'          => $uriId,
			'guid'            => 'guid-' . $uriId,
			'verb'            => Activity::POST,
			'thr-parent-id'   => $uriId,
			'quote-uri-id'    => null,
			'quote-uri'       => null,
			'question-id'     => null,
			'created'         => '2026-12-28 23:30:00',
			'received'        => '2026-12-28 23:30:01',
			'title'           => '',
			'body'            => 'Text',
			'content-warning' => '',
			'sensitive'       => 0,
			'has-media'       => 1,
			'plink'           => 'https://remote.test/post/' . $uriId,
			'author-id'       => 7,
			'author-name'     => 'Joe Doe',
			'author-nick'     => 'joe',
			'author-link'     => 'https://remote.test/joe',
			'owner-id'        => 7,
		], $fields);
	}

	private static function media(int $type, string $name, ?int $width = null): PostMedia
	{
		return new PostMedia(1, new Uri('https://remote.test/' . $name), $type, new MimeType('image', 'png'), null, $width, $width, id: 5, description: 'Description', name: $name);
	}

	/**
	 * @param array[]                    $entries     Posts and reshares of the owner
	 * @param array[]                    $public      Posts of other authors
	 * @param array<string, PostMedia[]> $attachments
	 * @param int                        $visitor     User ID, 0 for guests
	 */
	private function createBuilder(array $entries, array $public = [], array $attachments = [], int $visitor = 0): BlogPageBuilder
	{
		$database = self::createStub(Database::class);
		$database->method('selectToArray')->willReturnCallback(function (string $table, array $fields, array $condition, array $params = []) use ($entries, $public): array {
			$this->conditions[$table] = $condition;

			return match ($table) {
				'post-origin-view' => array_slice($entries, ...$params['limit']),
				'post-user-view'   => array_filter($public, fn (array $post): bool => ($post['verb'] !== Activity::POST) === str_contains($condition[0], '`thr-parent-id`')),
				'tag-view'         => [['uri-id' => 1, 'name' => 'New Year']],
				default            => [['uri-id' => 1, 'count' => 2], ['uri-id' => 1, 'count' => 3]],
			};
		});
		$database->method('count')->willReturn(count($entries));
		$database->method('selectFirst')->willReturnCallback(fn (string $table, array $fields, array $condition): array|bool => match (true) {
			str_contains($condition[0], '`received` >') => false,
			str_contains($condition[0], '`received` <') => ['guid' => 'older', 'received' => '2026-12-20 23:30:00'],
			default                                     => $entries[0] ?? false,
		});

		$media = self::createStub(PostMediaRepository::class);
		$media->method('selectByUriIds')->willReturnCallback(function (array $uriIds): array {
			$this->mediaQueries[] = $uriIds;

			return array_fill_keys($uriIds, [self::media(PostMedia::TYPE_IMAGE, 'any.png')]);
		});
		$media->method('splitMedia')->willReturnCallback(function (PostMedias $medias, array $links, bool $isLocal) use ($attachments): array {
			$attachments = count($medias) > 0 ? $attachments : [];
			$attachments += ['visual' => [], 'link' => [], 'additional' => [], 'hidden' => []];
			if ($isLocal) {
				$attachments = ['visual' => [...$attachments['visual'], ...$attachments['hidden']], 'hidden' => []] + $attachments;
			}

			return array_map(fn (array $medias): PostMedias => new PostMedias($medias), $attachments);
		});
		$media->method('mayEmbedUrl')->willReturnCallback(fn (): bool => $this->mayEmbed);

		$baseUrl = self::createStub(BaseURL::class);
		$baseUrl->method('__toString')->willReturn('https://friendica.test');

		$renderer = self::createStub(ThemeHtmlRenderer::class);
		$renderer->method('cleanBody')->willReturnArgument(0);
		$renderer->method('getWarning')->willReturnCallback(fn (array $post): string => $post['sensitive'] ? 'Sensitive' : '');
		$renderer->method('getHiddenMediaHint')->willReturnCallback(fn (array $post): string => $post['plink']);
		$renderer->method('getPlink')->willReturnCallback(fn (array $post): string => $post['plink']);
		$renderer->method('renderPoll')->willReturnCallback(fn (array $post): string => $post['question-id'] ? ' poll' : '');
		$renderer->method('renderPlayer')->willReturn('<player>');
		$renderer->method('renderNotes')->willReturnCallback(fn (array $notes, \DateTimeZone $timezone, string $moreUrl): string => ($moreUrl !== '' ? 'more:' : '') . implode(',', array_map(fn (array $note): string => $note['uri-id'] . str_repeat('?', count($note['hidden-media'])), $notes)));
		$renderer->method('renderBody')->willReturnCallback(fn (int $uriId, string $body, ?array $quoted): string => $body . ($quoted ? ' quote:' . $quoted['uri-id'] : ''));
		$renderer->method('renderContent')->willReturnCallback(
			fn (string $html, array $photos, array $players, array $links, string $warning, string $hint): string => $html
				. str_repeat(' +photo', count($photos)) . str_repeat(' +player', count($players)) . str_repeat(' +link', count($links)) . ($warning !== '' ? ' !' . $warning : '') . ($hint !== '' ? ' ?' . $hint : ''),
		);

		$l10n = self::createStub(L10n::class);
		$l10n->method('formatDateTimeByPattern')->willReturn('Monday|Mon|December|Dec');
		$l10n->method('getCurrentLang')->willReturn('en-us');
		$l10n->method('relativeTime')->willReturn('yesterday');

		$session = self::createStub(IHandleUserSessions::class);
		$session->method('getLocalUserId')->willReturn($visitor);

		$urls = new ThemeUrls($baseUrl);

		return new BlogPageBuilder(new BlogPosts($database), $media, new ThemePostBuilder($renderer, $media, $urls, $baseUrl, $l10n, $session), $urls, $session);
	}

	public function testIndex(): void
	{
		$data = $this->createBuilder([self::post(1), self::post(2), self::post(3)])->buildIndex(self::OWNER, 1, 2);

		self::assertEquals(new Page('index', 1, 1, '', 'https://friendica.test/~jane?page=2'), $data['page']);
		self::assertSame([1, 2], array_column($data['posts'], 'id'));

		$post = $data['posts'][0];
		self::assertSame('https://friendica.test/~jane/post/guid-1', $post->url);
		self::assertSame('2026-12-29 00:30', $post->created->format('Y-m-d H:i'));
		self::assertSame([['name' => 'New Year', 'url' => 'https://friendica.test/~jane/tagged/New%20Year']], $post->tags);
		self::assertSame(5, $post->reactions);
		self::assertNull($post->reshare);
	}

	public function testTotalPages(): void
	{
		$builder = $this->createBuilder([self::post(1), self::post(2), self::post(3), self::post(4), self::post(5)]);

		self::assertSame(3, $builder->buildIndex(self::OWNER, 1, 2, '', true)['page']->total);
		self::assertSame(3, $builder->buildIndex(self::OWNER, 3, 2, '', true)['page']->total);
		self::assertSame([1, 2, 3], array_column($builder->buildIndex(self::OWNER, 2, 2, '', true)['page']->jumps, 'number'));
	}

	public function testDay(): void
	{
		$data = $this->createBuilder([self::post(1)])->buildDay(self::OWNER, '2026-12-29', 1, 2);

		self::assertSame(['2026-12-28 23:00:00', '2026-12-29 22:59:59'], array_slice($this->conditions['post-origin-view'], -2));
		self::assertSame('Monday', $data['page']->day->names->day);
		self::assertSame('https://friendica.test/~jane/day/2026/12/21', $data['page']->day->previous);
		self::assertSame('', $data['page']->day->next);
	}

	public function testLastPageOfTag(): void
	{
		$data = $this->createBuilder([self::post(1), self::post(2), self::post(3)])->buildIndex(self::OWNER, 2, 2, 'garden');

		self::assertEquals(new Page('tag', 2, 2, 'https://friendica.test/~jane/tagged/garden', '', tag: 'garden'), $data['page']);
		self::assertSame([3], array_column($data['posts'], 'id'));
		self::assertSame(['garden', 42], array_slice($this->conditions['post-origin-view'], -2));
	}

	public function testConditionsHaveAllParameters(): void
	{
		$this->createBuilder([self::post(1, ['quote-uri-id' => 9])], [self::post(9)])->buildPermalink(self::OWNER, 'guid-1');
		$this->createBuilder([self::post(1)])->buildIndex(self::OWNER, 1, 2, 'garden');

		foreach (['post-origin-view', 'post-user-view'] as $view) {
			$condition = $this->conditions[$view];
			self::assertSame(substr_count(array_shift($condition), '?'), count($condition));
		}
	}

	public function testPermalink(): void
	{
		$data = $this->createBuilder([self::post(1)], [self::post(8), self::post(9)])->buildPermalink(self::OWNER, 'guid-1');

		self::assertEquals(new Page('permalink', 1, 1, '', 'https://friendica.test/~jane/post/older'), $data['page']);
		self::assertSame('8,9', $data['posts'][0]->notes);
		self::assertNull($this->createBuilder([])->buildPermalink(self::OWNER, 'unknown'));
	}

	public function testNotesAreSortedAndUnique(): void
	{
		$notes = [
			self::post(5, ['created' => '2026-12-28 12:00:00']),
			self::post(6, ['created' => '2026-12-28 13:00:00', 'verb' => Activity::ANNOUNCE]),
			self::post(7, ['created' => '2026-12-28 11:00:00', 'verb' => Activity::LIKE]),
			self::post(8, ['created' => '2026-12-28 11:00:00', 'verb' => Activity::LIKE]),
			self::post(9, ['created' => '2026-12-28 10:00:00', 'verb' => Activity::LIKE, 'author-id' => 8]),
		];
		$data = $this->createBuilder([self::post(1)], $notes)->buildPermalink(self::OWNER, 'guid-1');

		self::assertSame('9,8,5,6', $data['posts'][0]->notes);
		self::assertStringContainsString('`private` != ?', $this->conditions['post-user-view'][0]);
	}

	public function testReshare(): void
	{
		$reshare = self::post(1, ['verb' => Activity::ANNOUNCE, 'thr-parent-id' => 9, 'title' => null, 'body' => null]);
		$data    = $this->createBuilder([$reshare], [self::post(9, ['body' => 'Reshared'])])->buildIndex(self::OWNER, 1, 2);

		self::assertSame('Reshared', $data['posts'][0]->body);
		self::assertSame('https://friendica.test/~jane/post/guid-1', $data['posts'][0]->url);
		self::assertEquals(
			new Reshare(new Person('joe', 'Joe Doe', 'https://remote.test/joe', 'https://friendica.test/photo/contact/320/7'), 'https://remote.test/post/9'),
			$data['posts'][0]->reshare,
		);
	}

	public function testReshareOfUnavailablePostIsSkipped(): void
	{
		$entries = [self::post(1, ['verb' => Activity::ANNOUNCE, 'thr-parent-id' => 9]), self::post(2)];

		self::assertSame([2], array_column($this->createBuilder($entries)->buildIndex(self::OWNER, 1, 2)['posts'], 'id'));
		self::assertNull($this->createBuilder($entries)->buildPermalink(self::OWNER, 'guid-1'));
		self::assertStringContainsString('NOT `author-blocked`', $this->conditions['post-origin-view'][0]);
	}

	public function testQuote(): void
	{
		$quoted = [self::post(9, ['body' => 'Quoted'])];

		$post = $this->createBuilder([self::post(1, ['quote-uri-id' => 9])], $quoted)->buildIndex(self::OWNER, 1, 2)['posts'][0];
		self::assertSame('Text quote:9', $post->body);
		self::assertNull($post->reshare);

		$post = $this->createBuilder([self::post(1, ['quote-uri-id' => 9, 'body' => "[share guid='guid-9']Quoted[/share]"])], $quoted)->buildIndex(self::OWNER, 1, 2)['posts'][0];
		self::assertSame('Quoted', $post->body);
		self::assertSame('joe', $post->reshare->author->name);
	}

	public function testMissingQuoteWithoutTextIsSkipped(): void
	{
		$entries = [self::post(1, ['quote-uri-id' => 9, 'quote-uri' => 'https://remote.test/post/9', 'body' => '']), self::post(2)];

		self::assertSame([2], array_column($this->createBuilder($entries)->buildIndex(self::OWNER, 1, 2)['posts'], 'id'));
		self::assertNull($this->createBuilder($entries)->buildPermalink(self::OWNER, 'guid-1'));
	}

	public static function dataQuotesWithOwnContent(): array
	{
		return [
			'warning'   => [['content-warning' => 'Spoiler'], []],
			'sensitive' => [['sensitive' => 1], []],
			'photo'     => [[], ['visual' => [self::media(PostMedia::TYPE_IMAGE, 'photo.png')]]],
			'poll'      => [['question-id' => 3], []],
		];
	}

	#[DataProvider('dataQuotesWithOwnContent')]
	public function testQuoteWithOwnContentIsNoReshare(array $fields, array $attachments): void
	{
		$entries = [self::post(1, ['quote-uri-id' => 9, 'body' => ''] + $fields)];

		$post = $this->createBuilder($entries, [self::post(9)], $attachments)->buildIndex(self::OWNER, 1, 2)['posts'][0];

		self::assertNull($post->reshare);
		self::assertStringContainsString('quote:9', $post->body);
	}

	public function testExternalMediaIsLinkedWhenDisabled(): void
	{
		$this->mayEmbed = false;

		$video = ['visual' => [self::media(PostMedia::TYPE_VIDEO, 'video.mp4')]];
		$post  = $this->createBuilder([self::post(1)], [], $video, 23)->buildIndex(self::OWNER, 1, 2)['posts'][0];

		self::assertSame('link', $post->type);
		self::assertSame('', $post->embed);
		self::assertSame('https://remote.test/video.mp4', $post->link->url);
	}

	public function testPreviewImageOfLinksIsOnlyForUsers(): void
	{
		$link = ['link' => [new PostMedia(1, new Uri('https://remote.test/page'), PostMedia::TYPE_HTML, new MimeType('text', 'html'), null, preview: new Uri('https://remote.test/preview.png'), id: 5)]];

		self::assertSame('', $this->createBuilder([self::post(1)], [], $link)->buildIndex(self::OWNER, 1, 2)['posts'][0]->link->image);
		self::assertNotSame('', $this->createBuilder([self::post(1)], [], $link, 23)->buildIndex(self::OWNER, 1, 2)['posts'][0]->link->image);
	}

	public function testNotesAreLimited(): void
	{
		$comments   = array_map(fn (int $id): array => self::post($id), range(100, 159));
		$activities = array_map(fn (int $id): array => self::post($id, ['verb' => Activity::LIKE, 'author-id' => $id]), range(200, 249));

		$notes = $this->createBuilder([self::post(1)], [...$comments, ...$activities])->buildPermalink(self::OWNER, 'guid-1')['posts'][0]->notes;
		self::assertCount(110, explode(',', $notes));
		self::assertStringNotContainsString('more:', $notes);

		$notes = $this->createBuilder([self::post(1)], array_map(fn (int $id): array => self::post($id), range(100, 200)))->buildPermalink(self::OWNER, 'guid-1')['posts'][0]->notes;
		self::assertCount(100, explode(',', $notes));
		self::assertStringStartsWith('more:', $notes);
	}

	public function testMediaOfAllNotesIsLoadedAtOnce(): void
	{
		$this->createBuilder([self::post(1)], [self::post(8), self::post(9)])->buildPermalink(self::OWNER, 'guid-1');

		self::assertSame([[1], [8, 9]], $this->mediaQueries);
	}

	public function testHiddenMediaIsDisplayedToUsers(): void
	{
		$hidden = ['hidden' => [self::media(PostMedia::TYPE_IMAGE, 'photo.png', 800)]];
		$post   = $this->createBuilder([self::post(1)], [], $hidden, 23)->buildIndex(self::OWNER, 1, 2)['posts'][0];

		self::assertSame('photo', $post->type);
		self::assertSame('Text', $post->body);
	}

	public function testHiddenMediaOfQuotesAndComments(): void
	{
		$hidden  = ['hidden' => [self::media(PostMedia::TYPE_IMAGE, 'photo.png', 800)]];
		$entries = [self::post(1, ['quote-uri-id' => 9, 'has-media' => 0])];
		$public  = [self::post(9)];

		$post = $this->createBuilder($entries, $public, $hidden)->buildPermalink(self::OWNER, 'guid-1')['posts'][0];
		self::assertSame('Text quote:9 ?https://remote.test/post/9', $post->body);
		self::assertSame('9?', $post->notes);

		$post = $this->createBuilder($entries, $public, $hidden, 23)->buildPermalink(self::OWNER, 'guid-1')['posts'][0];
		self::assertSame('Text quote:9', $post->body);
		self::assertSame('9', $post->notes);
	}

	public static function dataTypes(): array
	{
		$photo = self::media(PostMedia::TYPE_IMAGE, 'photo.png', 800);
		$other = self::media(PostMedia::TYPE_IMAGE, 'other.png');
		$video = self::media(PostMedia::TYPE_VIDEO, 'video.mp4');
		$audio = self::media(PostMedia::TYPE_AUDIO, 'audio.ogg');
		$hls   = self::media(PostMedia::TYPE_HLS, 'video.m3u8');
		$link  = self::media(PostMedia::TYPE_HTML, 'page');

		return [
			'text'            => [[], [], 'text', 'Text'],
			'photo'           => [[], ['visual' => [$photo]], 'photo', 'Text'],
			'photoset'        => [[], ['visual' => [$photo, $other]], 'photoset', 'Text'],
			'photo and link'  => [[], ['visual' => [$photo], 'link' => [$link]], 'photo', 'Text +link'],
			'photo and title' => [['title' => 'Title'], ['visual' => [$photo]], 'text', 'Text +photo'],
			'inline photo'    => [['body' => 'A [img]https://remote.test/photo.png[/img] B'], ['visual' => [$photo, $other]], 'text', 'A [img]https://remote.test/photo.png[/img] B +photo'],
			'video and photo' => [[], ['visual' => [$photo, $video]], 'video', 'Text +photo'],
			'audio'           => [[], ['visual' => [$audio]], 'audio', 'Text'],
			'stream'          => [[], ['visual' => [$hls]], 'link', 'Text'],
			'link'            => [[], ['link' => [$link]], 'link', 'Text'],
			'file'            => [[], ['additional' => [self::media(PostMedia::TYPE_DOCUMENT, 'file.pdf')]], 'link', 'Text'],
			'photo and file'  => [[], ['visual' => [$photo], 'additional' => [self::media(PostMedia::TYPE_DOCUMENT, 'file.pdf')]], 'photo', 'Text +link'],
			'poll'            => [['question-id' => 3], [], 'text', 'Text poll'],
			'missing quote'   => [['quote-uri-id' => 9, 'quote-uri' => 'https://remote.test/post/9', 'body' => 'Text [share]Quoted[/share]'], [], 'text', 'Text +link'],
			'link and title'  => [['title' => 'Title'], ['link' => [$link]], 'text', 'Text +link'],
			'hidden photo'    => [[], ['hidden' => [$photo]], 'text', 'Text ?https://remote.test/post/1'],
			'sensitive photo' => [['sensitive' => 1], ['visual' => [$photo]], 'text', 'Text +photo !Sensitive'],
		];
	}

	#[DataProvider('dataTypes')]
	public function testTypes(array $fields, array $attachments, string $type, string $body): void
	{
		$post = $this->createBuilder([self::post(1, $fields)], [], $attachments)->buildIndex(self::OWNER, 1, 2)['posts'][0];

		self::assertSame($type, $post->type);
		self::assertSame($body, $post->body);
		self::assertSame(in_array($type, ['video', 'audio'], true) ? '<player>' : '', $post->embed);
		self::assertCount(['photo' => 1, 'photoset' => 2][$type] ?? 0, $post->photos);
		self::assertSame($type === 'link', $post->link !== null);
	}
}
