<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Addon;

use Friendica\Contracts\Service\Templates;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;

class AddonTemplatesTest extends FixtureTestCase
{
	private const DIRECTORY = 'addon/zzaddontemplates/';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		mkdir(self::DIRECTORY . 'templates', 0777, true);
		file_put_contents(self::DIRECTORY . 'templates/greeting.tpl', '<p>Hello {{$name}}</p>');
	}

	protected function tearDown(): void
	{
		unlink(self::DIRECTORY . 'templates/greeting.tpl');
		rmdir(self::DIRECTORY . 'templates');
		rmdir(self::DIRECTORY);

		parent::tearDown();
	}

	public function testRendersATemplateOfTheAddonFolder(): void
	{
		$templates = DI::getDice()->create(Templates::class);

		$this->assertSame('<p>Hello World</p>', $templates->render('greeting.tpl', self::DIRECTORY, ['$name' => 'World']));
	}
}
