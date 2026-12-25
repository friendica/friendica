<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Base\App\Mode;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;
use Friendica\Delivery\Theme\Event\ThemeStartEvent;
use Psr\Container\ContainerInterface;

/**
 * What the theme frio does when the page is set up.
 */
class FrioPageInitTest extends FixtureTestCase
{
	/**
	 * Lets a fresh instance of the theme prepare the page, with the given Mode
	 */
	private function initPage(Mode $mode): void
	{
		$container = $this->createStub(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => $id === Mode::class ? $mode : $this->dice->create($id));

		/** @var \Friendica\Delivery\Theme\ThemeBootstrap&\Friendica\Delivery\Theme\InitializesPage $theme */
		$theme = require 'view/theme/frio/bootstrap.php';
		$theme->initTheme(new ThemeStartEvent($container));
		$theme->initPage();
	}

	private function mode(bool $isMobile): Mode
	{
		$mode = $this->createStub(Mode::class);
		$mode->method('isMobile')->willReturn($isMobile);

		return $mode;
	}

	public function testPageInitSetsNoMobileFlagOnDesktop(): void
	{
		$page             = DI::page();
		$page['htmlhead'] = '';

		$this->initPage($this->mode(false));

		$this->assertStringNotContainsString('is_mobile', $page['htmlhead']);
	}

	public function testPageInitSetsTheMobileFlag(): void
	{
		$page             = DI::page();
		$page['htmlhead'] = '';

		$this->initPage($this->mode(true));

		$this->assertStringContainsString('var is_mobile = 1;', $page['htmlhead']);
	}

	public function testPageInitSetsTheThemePath(): void
	{
		unset($GLOBALS['frio']);

		$this->assertTrue(DI::themeHelper()->startTheme('frio'));

		$this->assertSame('view/theme/frio', $GLOBALS['frio'] ?? null);
	}
}
