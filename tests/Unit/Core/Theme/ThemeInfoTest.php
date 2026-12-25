<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Theme;

use Friendica\Delivery\Theme\ThemeInfo;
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
			 */
			TXT, true, true);

		$this->assertSame([
			'name'         => 'My Theme',
			'description'  => 'My cool: theme',
			'author'       => [['name' => 'John ', 'link' => 'https://example.test/john'], ['name' => 'Jane']],
			'maintainer'   => [['name' => 'Robin ', 'link' => 'https://example.test/robin']],
			'version'      => '1.2.3',
			'credits'      => '',
			'experimental' => true,
			'unsupported'  => true,
			'features'     => ['compose_page', 'advanced_composer'],
		], $info->toArray());
	}

	public function testUnknownKeysAndLinesWithoutAColonAreIgnored(): void
	{
		$info = ThemeInfo::fromString('mytheme', "/**\n * Something: else\n * Extends: frio\n * just text\n */");

		$this->assertSame('mytheme', $info->toArray()['name']);
		$this->assertArrayNotHasKey('extends', $info->toArray());
	}
}
