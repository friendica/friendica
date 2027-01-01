<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Core\Hook;
use Friendica\Core\Theme;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

/**
 * Schemes for frio are dropped as files into view/theme/frio/scheme/, like Bookface does it.
 *
 * Pins down what such a scheme can rely on, so that a change of the theme system does not break it.
 */
class FrioSchemeTest extends FixtureTestCase
{
	private const SCHEME = 'zzschemetest';

	private const DIRECTORY = 'view/theme/frio/scheme/';

	protected function setUp(): void
	{
		parent::setUp();

		file_put_contents(self::DIRECTORY . self::SCHEME . '.php', <<<'PHP_WRAP'
								<?php
								/*
								 * Name: ZZ Scheme Test
								 * Author: Somebody
								 * Overwrites: nav_bg, link_color
								 * Accented: yes
								 * Version: 2.0
								 */
								use Friendica\DI;
								require_once 'view/theme/frio/php/PHPColors/Color.php';

								$accentColor      = new Color($scheme_accent);
								$nav_bg           = '#123456';
								$link_color       = '#' . $accentColor->lighten(10);
								$background_color = DI::pConfig()->get($uid ?? 0, 'frio', 'background_color') ?: '#fedcba';
								$font_color       = '#010203';
								PHP_WRAP);
		file_put_contents(self::DIRECTORY . self::SCHEME . '.css', ".zz-scheme { color: \$font_color; background: \$nav_bg; }\n");

		Theme::install('frio');
		DI::appHelper()->setCurrentTheme('frio');
	}

	protected function tearDown(): void
	{
		unlink(self::DIRECTORY . self::SCHEME . '.php');
		unlink(self::DIRECTORY . self::SCHEME . '.css');

		Theme::uninstall('frio');
		Hook::loadHooks();
		parent::tearDown();
	}

	public function testSchemeIsListedWithTheNameOfItsHeader(): void
	{
		require_once 'view/theme/frio/php/scheme.php';

		$this->assertSame('ZZ Scheme Test', frio_scheme_get_list()[self::SCHEME]);
	}

	public function testSchemeInfoComesFromItsHeader(): void
	{
		require_once 'view/theme/frio/php/scheme.php';

		$info = get_scheme_info(self::SCHEME);

		$this->assertSame('ZZ Scheme Test', $info['name']);
		$this->assertSame('2.0', $info['version']);
		$this->assertTrue($info['accented']);
		$this->assertSame(['nav_bg' => true, 'link_color' => true], array_map(static fn ($v): true => true, $info['overwrites']));
	}

	public function testSchemeInfoDoesNotDependOnTheThemeInUse(): void
	{
		require_once 'view/theme/frio/php/scheme.php';

		// Any theme but frio will do, the scheme files are only in the directory of frio
		DI::appHelper()->setCurrentTheme('vier');

		$info = get_scheme_info(self::SCHEME);

		$this->assertSame('ZZ Scheme Test', $info['name']);
		$this->assertTrue($info['accented']);
	}

	public function testStylesheetUsesTheValuesOfTheScheme(): void
	{
		DI::config()->set('frio', 'scheme', self::SCHEME);
		DI::config()->set('frio', 'scheme_accent', '#218f39');

		ob_start();
		try {
			require 'view/theme/frio/style.php';
		} finally {
			$css = (string) ob_get_clean();
		}

		// the scheme sets the variables, the template of the stylesheet uses them
		$this->assertStringContainsString('.zz-scheme { color: #010203; background: #123456; }', $css);
		// the scheme gets the accent color from the settings and derives the link color from it
		require_once 'view/theme/frio/php/PHPColors/Color.php';
		$this->assertStringContainsString('#' . (new \Color('#218f39'))->lighten(10), $css);
		$this->assertStringNotContainsString('$link_color', $css);
	}
}
