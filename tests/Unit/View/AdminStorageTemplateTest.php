<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\View;

use Friendica\Test\TemplateTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminStorageTemplateTest extends TemplateTestCase
{
	/**
	 * The module looks up the backend by the name in the URL.
	 */
	#[DataProvider('themeProvider')]
	public function testFormActionContainsTheBackendName(string $theme): void
	{
		$html = $this->renderTemplate('admin/storage.tpl', [
			'baseurl'               => 'https://friendica.local',
			'availablestorageforms' => [
				['name' => 'Database', 'prefix' => 'Database', 'form' => [], 'active' => true],
				['name' => 'Söme & Storage', 'prefix' => 'SmeStorage', 'form' => [], 'active' => false],
			],
		], $theme);

		self::assertSame('https://friendica.local/admin/storage/Database', $this->element($html, '//form')->getAttribute('action'));
		self::assertSame('https://friendica.local/admin/storage/S%C3%B6me%20%26%20Storage', $this->element($html, '//form', 1)->getAttribute('action'));
	}
}
