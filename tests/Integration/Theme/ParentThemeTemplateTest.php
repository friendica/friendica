<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Theme;

use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;

/**
 * A theme that names a parent theme uses the templates of the parent for everything it doesn't bring itself.
 */
class ParentThemeTemplateTest extends FixtureTestCase
{
	private const PARENT = 'zzparenttest';

	private const CHILD = 'zzchildtest';

	protected function setUp(): void
	{
		parent::setUp();

		$this->addTheme(self::PARENT, '', [
			'zz_own.tpl'     => 'parent',
			'zz_parent.tpl'  => 'parent includes {{include file="zz_partial.tpl"}}',
			'zz_partial.tpl' => 'the partial of the parent',
		]);
		$this->addTheme(self::CHILD, "Friendica\\DI::appHelper()->setThemeInfoValue('extends', '" . self::PARENT . "');", [
			'zz_own.tpl' => 'child',
		]);

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		Renderer::$template_engine_instance = [];

		DI::appHelper()->setCurrentTheme(self::CHILD);
	}

	protected function tearDown(): void
	{
		Renderer::$template_engine_instance = [];

		foreach ([self::PARENT, self::CHILD] as $theme) {
			$directory = 'view/theme/' . $theme;

			array_map(unlink(...), glob($directory . '/templates/*.tpl') ?: []);
			rmdir($directory . '/templates');
			unlink($directory . '/theme.php');
			rmdir($directory);
		}

		parent::tearDown();
	}

	/**
	 * @param array<string, string> $templates
	 */
	private function addTheme(string $theme, string $code, array $templates): void
	{
		$directory = 'view/theme/' . $theme;

		mkdir($directory . '/templates', 0777, true);
		file_put_contents($directory . '/theme.php', '<?php ' . $code);

		foreach ($templates as $file => $content) {
			file_put_contents($directory . '/templates/' . $file, $content);
		}
	}

	/**
	 * One test for all cases, because PHP loads the theme.php of the child only once per process.
	 */
	public function testTemplatesAreSearchedInChildThenParentThenBase(): void
	{
		$this->assertSame('child', $this->render('zz_own.tpl'));
		$this->assertSame('parent includes the partial of the parent', $this->render('zz_parent.tpl'));
		$this->assertStringEndsWith('/view/templates/field_input.tpl', Renderer::getMarkupTemplate('field_input.tpl'));
	}

	private function render(string $file): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate($file), []);
	}
}
