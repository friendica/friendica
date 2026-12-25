<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Content\Text;

use Exception;
use Friendica\Delivery\Content\Text\Markdown;
use Friendica\Test\FixtureTestCase;

class MarkdownTest extends FixtureTestCase
{
	public static function dataMarkdown()
	{
		$inputFiles = glob(__DIR__ . '/../../../Fixtures/content/text/markdown/*.md');

		$data = [];

		foreach ($inputFiles as $file) {
			$data[str_replace('.md', '', $file)] = [
				'input'    => file_get_contents($file),
				'expected' => file_get_contents(str_replace('.md', '.html', $file)),
			];
		}

		return $data;
	}

	/**
	 * Test convert different input Markdown text into HTML
	 *
	 *
	 * @param string $input    The Markdown text to test
	 * @param string $expected The expected HTML output
	 * @throws Exception
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataMarkdown')]
	public function testConvert(string $input, string $expected): void
	{
		$output = Markdown::convert($input);

		self::assertEquals($expected, $output);
	}

	public static function dataMarkdownText()
	{
		return [
			'bug-8358-double-decode' => [
				'expectedBBCode' => 'with the <sup> and </sup> tag',
				'markdown'       => 'with the &lt;sup&gt; and &lt;/sup&gt; tag',
			],
		];
	}

	/**
	 * Test convert Markdown to BBCode
	 *
	 *
	 * @param string $expectedBBCode Expected BBCode output
	 * @param string $markdown       Markdown text
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataMarkdownText')]
	public function testToBBCode(string $expectedBBCode, string $markdown): void
	{
		$actual = Markdown::toBBCode($markdown);

		self::assertEquals($expectedBBCode, $actual);
	}

	public static function dataRegexFailure(): array
	{
		return [
			'plain text' => [
				'expectedStart' => "*a* &amp; b<br>\n&lt;p word",
				'markdown'      => "*a* & b\n<p ",
			],
			'mentions stay links' => [
				'expectedStart' => 'Hi @<a href="https://friendica.local/profile/othercontact">Other</a> and @<a href="https://friendica.local/profile/friendcontact">Friend</a> &lt;p word',
				'markdown'      => 'Hi @{Other; https://friendica.local/profile/othercontact} and @{Friend; https://friendica.local/profile/friendcontact} <p ',
			],
			'other HTML is escaped' => [
				'expectedStart' => '@&lt;a href=&quot;https://example.com&quot; onclick=&quot;x()&quot;&gt;a&lt;/a&gt; @&lt;a href=&quot;javascript:x()&quot;&gt;b&lt;/a&gt; &lt;p word',
				'markdown'      => '@<a href="https://example.com" onclick="x()">a</a> @<a href="javascript:x()">b</a> <p ',
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataRegexFailure')]
	public function testConvertFallsBackToPlainTextOnRegexFailure(string $expectedStart, string $markdown): void
	{
		$jit            = ini_get('pcre.jit');
		$backtrackLimit = ini_get('pcre.backtrack_limit');
		ini_set('pcre.jit', '0');
		ini_set('pcre.backtrack_limit', '1000');

		try {
			$output = @Markdown::convert($markdown . str_repeat('word ', 1000));
		} finally {
			ini_set('pcre.jit', (string) $jit);
			ini_set('pcre.backtrack_limit', (string) $backtrackLimit);
		}

		self::assertStringStartsWith($expectedStart, $output);
	}
}
