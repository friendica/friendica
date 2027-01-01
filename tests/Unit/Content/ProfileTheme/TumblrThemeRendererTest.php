<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\TumblrHtmlRenderer;
use Friendica\Content\ProfileTheme\TumblrScopeBuilder;
use Friendica\Content\ProfileTheme\TumblrThemeParser;
use Friendica\Content\ProfileTheme\TumblrThemeRenderer;
use Friendica\Content\ProfileTheme\ValueObject\DateNames;
use Friendica\Content\ProfileTheme\ValueObject\Day;
use Friendica\Content\ProfileTheme\ValueObject\Page;
use Friendica\Content\ProfileTheme\ValueObject\Person;
use Friendica\Content\ProfileTheme\ValueObject\Photo;
use Friendica\Content\ProfileTheme\ValueObject\Post;
use Friendica\Content\ProfileTheme\ValueObject\Reshare;
use Friendica\Core\L10n;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TumblrThemeRendererTest extends TestCase
{
	private const FIXTURES = __DIR__ . '/../../../Fixtures/profile-theme/';

	private function render(string $html, array $data = [], array $values = []): string
	{
		$data += require self::FIXTURES . 'data.php';

		$l10n = self::createStub(L10n::class);
		$l10n->method('formatDateTimeBySkeleton')->willReturnCallback(fn (\DateTimeInterface $date, string $skeleton): string => $date->format('Y-m-d') . '/' . $skeleton);

		$l10n->method('t')->willReturnCallback(fn (string $text): string => 'T:' . $text);

		return (new TumblrThemeRenderer($l10n))->render(
			(new TumblrThemeParser())->parse($html),
			(new TumblrScopeBuilder(self::createStub(TumblrHtmlRenderer::class)))->build($data['blog'], $data['page'], $data['posts']),
			$values,
		);
	}

	/** @return list<Post> */
	private function selectPost(int $id): array
	{
		return array_values(array_filter((require self::FIXTURES . 'data.php')['posts'], fn (Post $post): bool => $post->id === $id));
	}

	/**
	 * @template T of object
	 * @param T $object
	 * @return T Copy of the object with other values
	 */
	private function with(object $object, array $values): object
	{
		return new ($object::class)(...array_merge(get_object_vars($object), $values));
	}

	public function testDefaultThemeHasNoUnknownTags(): void
	{
		$html = $this->render(file_get_contents(__DIR__ . '/../../../../view/profile_themes/default.tpl'));

		self::assertDoesNotMatchRegularExpression('~\{/?(?:block|lang|color|font|if):~', $html);
		self::assertStringContainsString('<article class="post photo">', $html);
		self::assertStringNotContainsString('<script', $html);
	}

	public static function dataLanguage(): array
	{
		return ['default' => ['default'], 'minimal' => ['minimal'], 'simple' => ['simple'], 'shermy' => ['shermy']];
	}

	#[DataProvider('dataLanguage')]
	public function testLanguageOfThePage(string $name): void
	{
		$theme = file_get_contents(__DIR__ . '/../../../../view/profile_themes/' . $name . '.tpl');
		$blog  = (require self::FIXTURES . 'data.php')['blog'];

		self::assertStringContainsString('<html lang="de">', $this->render($theme));
		// Tumblr has no block for this language
		self::assertStringContainsString('<html lang="cs">', $this->render($theme, ['blog' => $this->with($blog, ['language' => 'cs'])]));
	}

	public static function dataColorScheme(): array
	{
		return ['default' => ['default'], 'minimal' => ['minimal']];
	}

	#[DataProvider('dataColorScheme')]
	public function testColorScheme(string $name): void
	{
		$theme = file_get_contents(__DIR__ . '/../../../../view/profile_themes/' . $name . '.tpl');

		self::assertStringContainsString('@media (prefers-color-scheme: dark) {', $this->render($theme));
		self::assertStringContainsString('@media not all {', $this->render($theme, [], ['select:color scheme' => 'not all']));
		self::assertStringContainsString('@media all {', $this->render($theme, [], ['select:color scheme' => 'all']));
	}

	public function testRenderTheme(): void
	{
		$html = $this->render(file_get_contents(self::FIXTURES . 'theme.html'));

		self::assertStringContainsString('<title>Jane &amp; the garden</title>', $html);
		self::assertStringContainsString('color:#333333;font:17px/1.6 Georgia, serif}', $html);
		self::assertStringContainsString('a{color:#529ECC}', $html);
		self::assertStringContainsString('rgba(51,51,51, .2)', $html);
		self::assertStringContainsString('<article class="text garden new_year">', $html);
		self::assertStringContainsString('<article class="link reblog">', $html);
		self::assertStringContainsString('width="500" height="300" alt="Snow on the &quot;shed&quot;"', $html);
		self::assertStringContainsString('<a href="https://www.example.com/seeds?a=1&amp;b=2" >Saving seeds</a>', $html);
		self::assertSame(7, substr_count($html, '<article'));
		self::assertStringNotContainsString('{block:', $html);
		self::assertStringNotContainsString('{/block:', $html);
	}

	public function testPostContentIsNotParsed(): void
	{
		self::assertStringContainsString(
			'A tag like {Title} in a post stays as it is.',
			$this->render('{block:Posts}{Body}{/block:Posts}'),
		);
	}

	public function testInnerScopeWins(): void
	{
		self::assertSame(
			'Jane &amp; the garden: Winter &lt;break&gt;',
			$this->render('{Title}: {block:Posts}{block:Title}{Title}{/block:Title}{/block:Posts}'),
		);
	}

	public function testPermalinkPage(): void
	{
		$theme = '{block:PermalinkPage}{PostTitle}{/block:PermalinkPage}{block:IndexPage}index{/block:IndexPage}'
			. '{block:Pagination}pages{/block:Pagination}{block:PreviousPost}newer{/block:PreviousPost}{block:NextPost} {NextPost} {/block:NextPost}'
			. '{block:Posts}{block:PostNotes}{PostNotes}{/block:PostNotes}{/block:Posts}';

		$page = new Page('permalink', 1, 1, '', '/~jane/post/6');

		self::assertSame(
			'Winter &lt;break&gt; /~jane/post/6 <ol class="notes"><li class="note">Joe: Enjoy the break!</li></ol>',
			$this->render($theme, ['page' => $page, 'posts' => $this->selectPost(7)]),
		);
		self::assertSame('indexpages', $this->render($theme));
	}

	public function testSummaryDoesNotContainHiddenContent(): void
	{
		$body  = '<details><summary>Movie</summary><p>The end <details><summary>More</summary>x</details> is sad</p></details>';
		$posts = [$this->with($this->selectPost(7)[0], ['title' => '', 'body' => $body])];

		$page = new Page('permalink', 1, 1, '', '');

		self::assertSame('Movie', $this->render('{PostSummary}', ['page' => $page, 'posts' => $posts]));
	}

	public static function dataConditions(): array
	{
		return [
			'enabled'       => ['{block:IfShowTags}yes{/block:IfShowTags}', [], 'yes'],
			'disabled'      => ['{block:IfShowTags}yes{/block:IfShowTags}', ['if:show tags' => '0'], ''],
			'not enabled'   => ['{block:IfNotShowTags}no{/block:IfNotShowTags}', ['if:show tags' => '0'], 'no'],
			'empty text'    => ['{block:IfIntro}{text:Intro}{/block:IfIntro}', [], ''],
			'other case'    => ['{text:INTRO}', ['text:intro' => 'Hi'], 'Hi'],
			'text'          => ['{block:IfIntro}{text:Intro}{/block:IfIntro}', ['text:intro' => '<Hi>'], '&lt;Hi&gt;'],
			'empty image'   => ['{block:IfNotLogoImage}none{/block:IfNotLogoImage}', [], 'none'],
			'unknown block' => ['{block:Submission}x{/block:Submission}', [], ''],
		];
	}

	#[DataProvider('dataConditions')]
	public function testConditions(string $html, array $values, string $expected): void
	{
		$options = '<meta name="if:Show tags" content="1"><meta name="text:Intro" content=""><meta name="image:Logo image" content="">';

		self::assertSame($options . $expected, $this->render($options . $html, [], $values));
	}

	public static function dataTransformations(): array
	{
		return [
			'plaintext'      => ['{PlaintextDescription}', 'Notes about plants and code'],
			'JavaScript'     => ['{JSDescription}', '"\u003Cp\u003ENotes about \u003Cem\u003Eplants\u003C\/em\u003E and code\u003C\/p\u003E"'],
			'JS plaintext'   => ['{JSPlaintextDescription}', '"Notes about plants and code"'],
			'URL encoded'    => ['{URLEncodedTitle}', 'Jane%20%26%20the%20garden'],
			'RGB'            => ['{RGBTitleColor}', '68,68,68'],
			'size fallback'  => ['{RSS-64}', 'https://friendica.local/feed/jane/'],
			'unknown'        => ['{AskLabel}', ''],
			'lowercase'      => ['{currentpage}/{totalpages} {unknown} a{b}', '1/3 {unknown} a{b}'],
			'years'          => ['&copy; {CopyrightYears}', '&copy; 2020-2026'],
			'language'       => ['{block:German}de{/block:German}{block:NotGerman}x{/block:NotGerman}{block:English}x{/block:English}', 'de'],
			'followed'       => ['{block:Following}{block:Followed}{FollowedTitle}{/block:Followed}{/block:Following}', 'Joe Doe'],
			'jump pages'     => ['{block:JumpPagination length="2"}{block:CurrentPage}[{PageNumber}]{/block:CurrentPage}{block:JumpPage}<{URL}>{/block:JumpPage}{/block:JumpPagination}', '[1]<https://friendica.local/~jane?page=2>'],
			'links'          => ['<a href="/">, <a href="/tagged/b">, <a href=\'/archive\'>, <a href="/rss">, <a href="//x.test/">, <a href="/other">', '<a href="https://friendica.local/~jane">, <a href="https://friendica.local/~jane/tagged/b">, <a href=\'https://friendica.local/~jane\'>, <a href="https://friendica.local/feed/jane/">, <a href="//x.test/">, <a href="/other">'],
			'page numbers'   => ['{lang:Page CurrentPage of TotalPages}', 'Page 1 of 3'],
			'localized text' => ['{lang:More from BlogURL}', 'More from https://friendica.local/~jane'],
			'translated'     => ['{lang:Newer posts}, {lang:Next page}, {lang:No results found}', 'T:newer, T:older, T:No results.'],
			'text variant'   => ['{lang:More from BlogURL 2}', 'More from https://friendica.local/~jane'],
		];
	}

	#[DataProvider('dataTransformations')]
	public function testTransformations(string $html, string $expected): void
	{
		self::assertSame($expected, $this->render($html));
	}

	public function testNestedListIsNotMultiplied(): void
	{
		self::assertSame('xxxxxxx', $this->render('{block:Posts}x{block:Posts}y{/block:Posts}{/block:Posts}'));
	}

	public function testOutputIsLimited(): void
	{
		$this->expectException(\OverflowException::class);

		$this->render('{block:Posts}' . str_repeat(str_repeat('x', 1000) . '{Title}', 2000) . '{/block:Posts}');
	}

	public static function dataExpensiveThemes(): array
	{
		return [
			'dates'             => ['{Month} {Year}|', 1000],
			'empty blocks'      => ['{block:IfX}{/block:IfX}', 60000],
			'empty lists'       => ['{block:Tags}{/block:Tags}', 60000],
			'unknown variables' => ['{Unknown}', 60000],
			'plain text'        => ['{PlaintextBody}', 200],
			'language string'   => ['{lang:' . str_repeat('PostTitle ', 1000) . '}', 200],
		];
	}

	#[DataProvider('dataExpensiveThemes')]
	public function testTimeIsLimited(string $tag, int $count): void
	{
		$post = $this->with($this->selectPost(7)[0], ['body' => str_repeat('<b></b>', 10000)]);

		$this->expectException(\OverflowException::class);

		$this->render('{block:Posts}' . str_repeat($tag, $count) . '{/block:Posts}', ['posts' => array_fill(0, 10, $post)]);
	}

	public function testHeaderImage(): void
	{
		$data  = require self::FIXTURES . 'data.php';
		$theme = '{block:ShowHeaderImage}{HeaderImage}{block:StretchHeaderImage} cover{/block:StretchHeaderImage}{block:NoStretchHeaderImage} contain{/block:NoStretchHeaderImage}{/block:ShowHeaderImage}';

		self::assertSame('', $this->render($theme));
		self::assertSame('https://friendica.local/header.jpg cover', $this->render($theme, ['blog' => $this->with($data['blog'], ['header' => 'https://friendica.local/header.jpg'])]));
	}

	public function testDayPage(): void
	{
		$data = require self::FIXTURES . 'data.php';
		$day  = new Day(new \DateTimeImmutable('2026-12-28'), new DateNames('Montag', 'Mo', 'Dezember', 'Dez', ''), 'https://friendica.local/~jane/day/2026/12/20', '');
		$page = $this->with($data['page'], ['type' => 'day', 'day' => $day]);

		self::assertSame(
			'2026-12-28/yMMMMEEEEd https://friendica.local/~jane/day/2026/12/20',
			$this->render('{block:DayPage}{lang:Posted on DayOfWeek Month DayOfMonth Year 3}{/block:DayPage}{block:DayPagination}{block:PreviousDayPage} {PreviousDayPage}{/block:PreviousDayPage}{block:NextDayPage}x{/block:NextDayPage}{/block:DayPagination}', ['page' => $page]),
		);
	}

	public function testReblogTrail(): void
	{
		$data  = require self::FIXTURES . 'data.php';
		$post  = $this->with($data['posts'][0], ['body' => 'Text', 'reshare' => new Reshare(new Person('joe', 'Joe', 'https://remote.test/joe', '/joe.png'), 'https://remote.test/post/9')]);
		$theme = '{block:Posts}{block:NotReblog}{Body}{/block:NotReblog}{block:Reblogs}{Username} {Permalink}{block:HasAvatar} {PortraitURL-64}{/block:HasAvatar}: {Body}{/block:Reblogs}{/block:Posts}';

		self::assertSame('joe https://remote.test/post/9 /joe.png: Text', $this->render($theme, ['posts' => [$post]]));
		self::assertSame('Text', $this->render($theme, ['posts' => [$this->with($post, ['reshare' => null])]]));
	}

	public function testTagHeading(): void
	{
		$data = require self::FIXTURES . 'data.php';

		self::assertSame('#BlogURL', $this->render('{block:TagPage}{lang:TagResultCount posts tagged Tag 3}{/block:TagPage}', ['page' => $this->with($data['page'], ['type' => 'tag', 'tag' => 'BlogURL'])]));
	}

	public static function dataDates(): array
	{
		return [
			'English order'   => ['{Month} {DayOfMonth}{DayOfMonthSuffix}, {Year}', '2026-12-28/MMMMdy'],
			'time'            => ['{ShortMonth} {DayOfMonth}{DayOfMonthSuffix} at {12Hour}:{Minutes}{AmPm}', '2026-12-28/MMMdjm'],
			'only the month'  => ['{Month}<b>{DayOfMonth}{DayOfMonthSuffix}</b>', 'Dezember<b>28</b>'],
			'attribute'       => ['<a href="/x/{Year}/{MonthNumber}">{MonthNumber}/{Year}</a>', '<a href="/x/2026/12">2026-12-28/My</a>'],
			'repeated values' => ['{Month} {ShortMonth}', 'Dezember Dez'],
			'no separator'    => ['{Year}{MonthNumber}', '202612'],
		];
	}

	#[DataProvider('dataDates')]
	public function testDates(string $theme, string $expected): void
	{
		self::assertSame($expected, $this->render('{block:Posts}' . $theme . '{/block:Posts}', ['posts' => $this->selectPost(7)]));
	}

	public function testImagePageIsReplacedByImage(): void
	{
		$photo = new Photo('https://friendica.local/photo/a-0.jpg', 1000, 600, '');

		self::assertSame(
			'<a href="https://friendica.local/photo/a-0.jpg">',
			$this->render('{block:Posts}{block:Photo}<a href="/image/{PostID}">{/block:Photo}{/block:Posts}', ['posts' => [$this->with($this->selectPost(6)[0], ['photos' => [$photo]])]]),
		);
	}

	public static function dataUnsupported(): array
	{
		return [
			'search'         => ['<form class="x" action="/search" method="get"><input name="q" value="{SearchQuery}"><button>Go</button></form>', ''],
			'search in list' => ['<ul><li><form action="{BlogURL}search"><input></form></li></ul>', '<ul></ul>'],
			'two searches'   => ['<form action="/search"></form>-<form action="/search/"></form>', '-'],
			'frame'          => ['a<iframe src="https://www.tumblr.com/x"></iframe>b', 'ab'],
			'follow'         => ['<a href="https://www.tumblr.com/follow/{text:Name}" {Target}>{lang:Follow on Tumblr}</a>', ''],
			'other form'     => ['<form action="/research"><input></form>', '<form action="/research"><input></form>'],
			'credits'        => ['<a href="https://www.tumblr.com/theme/1">Theme</a>', '<a href="https://www.tumblr.com/theme/1">Theme</a>'],
		];
	}

	#[DataProvider('dataUnsupported')]
	public function testUnsupportedElementsAreRemoved(string $theme, string $expected): void
	{
		self::assertSame($expected, $this->render($theme));
	}

	public function testUnsupportedLinksAreRemoved(): void
	{
		self::assertSame(
			'<li></li><a href="/asking">asking</a>',
			$this->render('<li><a class="x" href="/ask"><i class="icon"></i> Ask <b>me</b></a><a href=\'{BlogURL}submit\'>Submit</a></li><a href="/asking">asking</a>', []),
		);
		self::assertSame(
			'<ul><li><a href="https://friendica.local/~jane">Home</a></li></ul>',
			$this->render('<ul><li><a href="/">Home</a></li><li class="x"> <a href="/archive" {Target}>{lang:Archive}</a> </li></ul><a href="{BlogURL}random">{lang:Random}</a>', []),
		);
	}
}
