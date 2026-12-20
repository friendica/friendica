<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Theme;

use Friendica\Core\Theme\ThemeInfo;
use PHPUnit\Framework\TestCase;

class ThemeInfoTest extends TestCase
{
	public function testAnEmptyCommentGivesTheDefaults(): void
	{
		$info = ThemeInfo::fromString('mytheme', '');

		$this->assertSame([
			'name'         => 'mytheme',
			'description'  => '',
			'author'       => [],
			'maintainer'   => [],
			'version'      => '',
			'credits'      => '',
			'experimental' => false,
			'unsupported'  => false,
			'features'     => [],
		], $info->toArray());
	}

	public function testTheCommentIsParsed(): void
	{
		$info = ThemeInfo::fromString('mytheme', <<<'TXT'
			/**
			 * Name: My Theme
			 * Description: My cool: theme
			 * Version: 1.2.3
			 * Author: John <https://example.test/john>
			 * Author: Jane
			 * Maintainer: Robin <https://example.test/robin>
			 * Features: compose_page, advanced_composer
			 * Extends: frio
			 * Template-Engine: smarty3
			 * Item-Image-Size: 400
			 */
			TXT, true, true);

		$this->assertSame([
			'name'            => 'My Theme',
			'description'     => 'My cool: theme',
			'author'          => [['name' => 'John ', 'link' => 'https://example.test/john'], ['name' => 'Jane']],
			'maintainer'      => [['name' => 'Robin ', 'link' => 'https://example.test/robin']],
			'version'         => '1.2.3',
			'credits'         => '',
			'experimental'    => true,
			'unsupported'     => true,
			'features'        => ['compose_page', 'advanced_composer'],
			'extends'         => 'frio',
			'template_engine' => 'smarty3',
			'item_image_size' => 400,
		], $info->toArray());
		$this->assertSame('frio', $info->getExtends());
		$this->assertSame('smarty3', $info->getTemplateEngine());
		$this->assertSame(400, $info->getItemImageSize());
	}

	public function testUnknownKeysAndLinesWithoutAColonAreIgnored(): void
	{
		$info = ThemeInfo::fromString('mytheme', "/**\n * Something: else\n * just text\n */");

		$this->assertSame('mytheme', $info->toArray()['name']);
		$this->assertNull($info->getExtends());
		$this->assertNull($info->getTemplateEngine());
		$this->assertNull($info->getItemImageSize());
	}
}
