<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\App\Mode;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

/**
 * What the theme frio does when the page is set up.
 */
class FrioPageInitTest extends FixtureTestCase
{
	public function testPageInitSetsNoMobileFlagOnDesktop(): void
	{
		$desktop = $this->createStub(Mode::class);
		$desktop->method('isMobile')->willReturn(false);

		$page             = DI::page();
		$page['htmlhead'] = '';

		$this->assertTrue(DI::themeHelper()->startTheme('frio', [Mode::class => $desktop]));

		$this->assertStringNotContainsString('is_mobile', $page['htmlhead']);
	}

	public function testPageInitSetsTheMobileFlag(): void
	{
		$mobile = $this->createStub(Mode::class);
		$mobile->method('isMobile')->willReturn(true);

		$page             = DI::page();
		$page['htmlhead'] = '';

		$this->assertTrue(DI::themeHelper()->startTheme('frio', [Mode::class => $mobile]));

		$this->assertStringContainsString('var is_mobile = 1;', $page['htmlhead']);
	}

	public function testPageInitSetsTheThemePath(): void
	{
		unset($GLOBALS['frio']);

		$this->assertTrue(DI::themeHelper()->startTheme('frio', [Mode::class => $this->createStub(Mode::class)]));

		$this->assertSame('view/theme/frio', $GLOBALS['frio'] ?? null);
	}

	public function testPageInitIsDoneOnce(): void
	{
		$mobile = $this->createStub(Mode::class);
		$mobile->method('isMobile')->willReturn(true);

		$page             = DI::page();
		$page['htmlhead'] = '';

		DI::themeHelper()->startTheme('frio', [Mode::class => $mobile]);
		DI::themeHelper()->startTheme('frio', [Mode::class => $mobile]);

		$this->assertSame(1, substr_count($page['htmlhead'], 'var is_mobile = 1;'));
	}
}
