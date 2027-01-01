<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\ProfileTheme;

use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\ProfileTheme\ThemeHtmlRenderer;
use Friendica\Content\ProfileTheme\ValueObject\Link;
use Friendica\Content\ProfileTheme\ValueObject\Photo;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Network\Entity\MimeType;
use Friendica\Protocol\Activity;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;

class ThemeHtmlRendererTest extends FixtureTestCase
{
	private const URI_ID = 20001;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	private function renderQuote(string $body): string
	{
		$photo  = new PostMedia(self::URI_ID, new Uri('https://remote.test/photo.png'), PostMedia::TYPE_IMAGE, new MimeType('image', 'png'), null);
		$quoted = [
			'uri-id'        => self::URI_ID,
			'uri'           => 'https://remote.test/post/1',
			'guid'          => 'guid-1',
			'plink'         => 'https://remote.test/post/1',
			'network'       => Protocol::ACTIVITYPUB,
			'created'       => '2026-12-28 23:30:00',
			'title'         => '',
			'body'          => $body,
			'author-name'   => 'Joe Doe',
			'author-link'   => 'https://remote.test/joe',
			'author-avatar' => '',
			'hidden-media'  => new PostMedias([$photo]),
		];

		return $this->dice->create(ThemeHtmlRenderer::class)->renderBody(self::URI_ID, 'Text', $quoted);
	}

	public function testHiddenMediaOfQuotedPost(): void
	{
		$html = $this->renderQuote('Quoted text [img]https://remote.test/photo.png[/img]');

		self::assertStringContainsString('Quoted text', $html);
		self::assertStringNotContainsString('photo.png', $html);
	}

	public function testVisibleMediaOfQuotedPostIsKept(): void
	{
		foreach (['https://remote.test/photo.png', 'https://friendica.local/visible.png'] as $url) {
			DI::dba()->insert('post-media', ['uri-id' => self::URI_ID, 'url' => $url, 'type' => PostMedia::TYPE_IMAGE, 'mimetype' => 'image/png']);
		}

		$html = $this->renderQuote('Quoted text');

		self::assertStringContainsString('visible.png', $html);
		self::assertStringNotContainsString('photo.png', $html);
	}

	public function testAuthorOfNotesIsEscaped(): void
	{
		$note = ['uri-id' => self::URI_ID, 'verb' => Activity::ANNOUNCE, 'body' => '', 'author-id' => 7, 'author-name' => 'Joe <b>', 'author-link' => 'https://remote.test/joe'];

		$html = $this->dice->create(ThemeHtmlRenderer::class)->renderNotes([$note], new \DateTimeZone('UTC'));

		self::assertStringContainsString('<a href="https://remote.test/joe">Joe &lt;b&gt;</a> reshared this.', $html);
	}

	private function renderNote(array $fields): string
	{
		$note = $fields + [
			'uri-id'          => self::URI_ID,
			'verb'            => Activity::POST,
			'body'            => 'Comment',
			'author-id'       => 7,
			'author-name'     => 'Joe',
			'author-link'     => 'https://remote.test/joe',
			'plink'           => 'https://remote.test/post/1',
			'created'         => '2026-12-28 23:30:00',
			'content-warning' => '',
			'sensitive'       => false,
			'hidden-media'    => new PostMedias(),
		];

		return $this->dice->create(ThemeHtmlRenderer::class)->renderNotes([$note], new \DateTimeZone('Europe/Berlin'), 'https://friendica.local/display/1');
	}

	public function testComment(): void
	{
		$html = $this->renderNote([]);

		self::assertStringContainsString('<li class="note reply">', $html);
		self::assertStringContainsString('<div class="answer_content">Comment</div>', $html);
		self::assertMatchesRegularExpression('~<time>[^<]*29[^<]*</time>~', $html, 'The time zone changes the day');
		self::assertStringContainsString('<a class="more_notes_link" href="https://friendica.local/display/1">', $html);
		self::assertStringNotContainsString('<details>', $html);
	}

	/** @return array<string, array{array, string}> */
	public static function dataWarnings(): array
	{
		return [
			'own text'  => [['content-warning' => 'Spoiler', 'sensitive' => true], 'Spoiler'],
			'sensitive' => [['sensitive' => true], 'Sensitive content'],
		];
	}

	#[DataProvider('dataWarnings')]
	public function testCommentWithWarning(array $fields, string $warning): void
	{
		self::assertStringContainsString('<summary>' . $warning . '</summary>', $this->renderNote($fields));
	}

	/** @return array<string, array{string, string}> */
	public static function dataHints(): array
	{
		return [
			'remote post' => ['https://remote.test/post/1?a=1&b=2', 'please go to the <a href="https://remote.test/post/1?a=1&amp;b=2">original post</a>'],
			'no address'  => ['', 'please log in'],
		];
	}

	#[DataProvider('dataHints')]
	public function testHiddenMediaOfComment(string $plink, string $hint): void
	{
		$photo = new PostMedia(self::URI_ID, new Uri('https://remote.test/photo.png'), PostMedia::TYPE_IMAGE, new MimeType('image', 'png'), null);

		$html = $this->renderNote(['body' => 'Comment [img]https://remote.test/photo.png[/img]', 'plink' => $plink, 'hidden-media' => new PostMedias([$photo])]);

		self::assertStringNotContainsString('photo.png', $html);
		self::assertStringContainsString($hint, $html);
	}

	/** @return array<string, array{string, string, string}> */
	public static function dataReactions(): array
	{
		return [
			'like'            => [Activity::LIKE, '', 'Joe</a> likes this.'],
			'like with emoji' => [Activity::LIKE, '🎉', 'Joe</a> 🎉'],
			'emoji'           => [Activity::EMOJIREACT, '🐧', 'Joe</a> 🐧'],
		];
	}

	#[DataProvider('dataReactions')]
	public function testReactions(string $verb, string $body, string $expected): void
	{
		$html = $this->renderNote(['verb' => $verb, 'body' => $body]);

		self::assertStringContainsString('<li class="note like">', $html);
		self::assertStringContainsString($expected, $html);
	}

	public function testNoNotes(): void
	{
		self::assertSame('', $this->dice->create(ThemeHtmlRenderer::class)->renderNotes([], new \DateTimeZone('UTC')));
	}

	public function testContent(): void
	{
		$renderer = $this->dice->create(ThemeHtmlRenderer::class);

		self::assertSame('<p>Text</p>', $renderer->renderContent('<p>Text</p>', [], [], []));

		$html = $renderer->renderContent(
			'<p>Text</p>',
			[new Photo('https://friendica.local/photo.png', 10, 10, 'A "cat"')],
			['<audio></audio>'],
			[new Link('https://remote.test/file.pdf', '')],
			'Spoiler',
			'<b>Hint</b>',
		);

		self::assertStringContainsString('<summary>Spoiler</summary>', $html);
		self::assertStringContainsString('<p>Text</p>', $html);
		self::assertStringContainsString('src="https://friendica.local/photo.png" alt="A &quot;cat&quot;"', $html);
		self::assertStringContainsString('<audio></audio>', $html);
		self::assertStringContainsString('<a href="https://remote.test/file.pdf">https://remote.test/file.pdf</a>', $html);
		self::assertStringContainsString('<em><b>Hint</b></em>', $html);
	}

	public function testPlayer(): void
	{
		$renderer = $this->dice->create(ThemeHtmlRenderer::class);

		$audio = $renderer->renderPlayer(new PostMedia(self::URI_ID, new Uri('https://remote.test/a.ogg'), PostMedia::TYPE_AUDIO, new MimeType('audio', 'ogg'), null, name: 'Song'));
		self::assertStringContainsString('<audio src="https://remote.test/a.ogg" controls>', $audio);
		self::assertStringContainsString('>Song</a>', $audio);

		$video = $renderer->renderPlayer(new PostMedia(self::URI_ID, new Uri('https://remote.test/v.mp4'), PostMedia::TYPE_VIDEO, new MimeType('video', 'mp4'), null, preview: new Uri('https://remote.test/v.png'), id: 5));
		self::assertStringContainsString('<video src="https://remote.test/v.mp4"', $video);
		self::assertStringContainsString('poster="' . DI::baseUrl() . '/photo/preview/', $video);
		self::assertStringContainsString('>https://remote.test/v.mp4</a>', $video);
	}
}
