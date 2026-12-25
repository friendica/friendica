<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Text;

use Friendica\Delivery\Content\Text\MarkdownParser;
use PHPUnit\Framework\TestCase;
use TypeError;
use UnexpectedValueException;

class MarkdownParserTest extends TestCase
{
	private string|false $backtrackLimit;
	private string|false $jit;

	protected function setUp(): void
	{
		parent::setUp();

		$this->backtrackLimit = ini_get('pcre.backtrack_limit');
		$this->jit            = ini_get('pcre.jit');
	}

	protected function tearDown(): void
	{
		ini_set('pcre.backtrack_limit', (string) $this->backtrackLimit);
		ini_set('pcre.jit', (string) $this->jit);

		parent::tearDown();
	}

	public function testTransform(): void
	{
		self::assertSame("<p><em>Hello</em> world</p>\n", (new MarkdownParser())->transform('*Hello* world'));
	}

	public function testTransformThrowsOnRegexFailure(): void
	{
		ini_set('pcre.jit', '0');
		ini_set('pcre.backtrack_limit', '1000');

		$this->expectException(UnexpectedValueException::class);

		// An unclosed block tag makes the library scan the rest of the text for the closing ">".
		@(new MarkdownParser())->transform('<p ' . str_repeat('word ', 1000));
	}

	public function testTransformRethrowsForeignTypeError(): void
	{
		$parser                  = new MarkdownParser();
		$parser->url_filter_func = fn (string $url): string => throw new TypeError('from the caller');

		$this->expectException(TypeError::class);
		$this->expectExceptionMessage('from the caller');

		$parser->transform('[link](https://example.com)');
	}
}
