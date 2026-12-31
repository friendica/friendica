<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\Content\ProfileTheme\ThemeOptions;
use Friendica\Content\ProfileTheme\TumblrTheme;
use Friendica\Content\ProfileTheme\TumblrThemeParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThemeOptionsTest extends TestCase
{
	private function createTheme(): TumblrTheme
	{
		return (new TumblrThemeParser())->parse(
			'<meta name="text:Link URL" content="https://friendica.local">'
			. '<meta name="color:Link" content="#FFF"><meta name="font:Body" content="Arial"><meta name="image:Logo" content="">'
			. '<meta name="if:Show tags" content="1"><meta name="select:-----">'
			. '<meta name="select:Width" title="Small" content="500"><meta name="select:Width" title="Large" content="700">',
		);
	}

	public function testSeparatorsAreNotEditable(): void
	{
		self::assertSame(
			['text:link url', 'color:link', 'font:body', 'image:logo', 'if:show tags', 'select:width'],
			array_keys((new ThemeOptions())->getEditable($this->createTheme())),
		);
	}

	public function testNamesOfVariablesAreNotChanged(): void
	{
		$option  = ['type' => 'color', 'name' => 'Text', 'default' => '{TitleColor}', 'choices' => []];
		$options = new ThemeOptions();

		self::assertSame('{TitleColor}', $options->normalize($option, '{TitleColor}'));
		self::assertSame(true, $options->isValid($option, $options->normalize($option, $option['default'])));
		self::assertSame('#aabbcc', $options->normalize($option, '#ABC'));
	}

	public static function dataValues(): array
	{
		return [
			'text'               => ['text:link url', "Line 1\n<b>", true],
			'empty text'         => ['text:link url', '', true],
			'default text'       => ['text:link url', 'https://friendica.local', false],
			'too long'           => ['text:link url', str_repeat('x', 10001), false],
			'color'              => ['color:link', '#a0B1c2', true],
			'color with alpha'   => ['color:link', 'rgba(0, 0, 0, .5)', true],
			'same color'         => ['color:link', '#ffffff', false],
			'no color'           => ['color:link', 'red;} body {', false],
			'font'               => ['font:body', '"Open Sans", sans-serif', true],
			'no font'            => ['font:body', 'Arial;}', false],
			'image'              => ['image:logo', 'https://friendica.local/logo.png', true],
			'image, no protocol' => ['image:logo', '//friendica.local/logo.png', true],
			'no image'           => ['image:logo', 'javascript:alert(1)', false],
			'disabled'           => ['if:show tags', '0', true],
			'no switch'          => ['if:show tags', 'yes', false],
			'select'             => ['select:width', '700', true],
			'unknown choice'     => ['select:width', '900', false],
			'unknown option'     => ['text:other', 'x', false],
		];
	}

	#[DataProvider('dataValues')]
	public function testGetChanged(string $key, string $value, bool $isChanged): void
	{
		self::assertSame($isChanged ? [$key => $value] : [], (new ThemeOptions())->getChanged($this->createTheme(), [$key => $value]));
	}
}
