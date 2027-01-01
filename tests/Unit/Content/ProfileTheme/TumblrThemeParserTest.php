<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\TumblrThemeParser;
use Friendica\Content\ProfileTheme\TumblrThemeRenderer;
use Friendica\Core\L10n;
use PHPUnit\Framework\TestCase;

class TumblrThemeParserTest extends TestCase
{
	public function testParseBlocksAndVariables(): void
	{
		$theme = (new TumblrThemeParser())->parse('<b>{block:Posts inlineMediaWidth="500"}{Title}{/block:posts}</b>');

		self::assertSame([
			'<b>',
			['type' => 'block', 'name' => 'posts', 'nodes' => [['type' => 'variable', 'name' => 'Title']]],
			'</b>',
		], $theme->nodes);
	}

	public function testParseOptions(): void
	{
		$theme = (new TumblrThemeParser())->parse(
			'<meta name="color:Content Background" content="#fff"/>'
			. "<META content='a > b &amp; c' name='text:Intro'>"
			. '<meta name="select:Layout" content="regular" title="Regular">'
			. '<meta name="select:Layout" content="grid" title="Grid">'
			. '<meta name="viewport" content="width=device-width">',
		);

		self::assertSame([
			'color:content background' => ['type' => 'color', 'name' => 'Content Background', 'default' => '#fff', 'choices' => []],
			'text:intro'               => ['type' => 'text', 'name' => 'Intro', 'default' => 'a > b & c', 'choices' => []],
			'select:layout'            => ['type' => 'select', 'name' => 'Layout', 'default' => 'regular', 'choices' => ['regular' => 'Regular', 'grid' => 'Grid']],
		], $theme->options);
	}

	public function testKeepsCssAndJavaScript(): void
	{
		$html = '<style>a{color:red}b{ margin: 0 }i{font:inherit;color:blue}</style><script>if(a){b}else{return}</script>';

		self::assertSame($html, (new TumblrThemeRenderer(self::createStub(L10n::class)))->render((new TumblrThemeParser())->parse($html), ['variables' => [], 'blocks' => []]));
	}

	public function testUnbalancedBlocksKeepTheirContent(): void
	{
		$theme = (new TumblrThemeParser())->parse('{block:Posts}a{block:Text}b{/block:Posts}c{/block:Text}{block:Photo}d');

		self::assertSame([
			['type' => 'block', 'name' => 'posts', 'nodes' => ['a', 'b']],
			'c',
			'd',
		], $theme->nodes);
	}
}
