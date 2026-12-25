<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Settings;

use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Base\Event\UserExportOptionsEvent;
use Friendica\Delivery\Module\Settings\UserExport;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;

final class UserExportOptionsEventTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', 1042);
	}

	public function testAnAddonCanAddAnExportOption(): void
	{
		$this->listenTo(UserExportOptionsEvent::NAME, function (UserExportOptionsEvent $event): void {
			$options   = $event->getOptionsArray();
			$options[] = ['settings/userexport/addon', 'Export of the addon', 'Description of the addon export'];

			$event->setOptionsArray($options);
		});

		$module = $this->dice->create(UserExport::class, [[]]);

		$html = (new \ReflectionMethod($module, 'content'))->invoke($module, []);

		self::assertStringContainsString('settings/userexport/addon', $html);
		self::assertStringContainsString('Export of the addon', $html);
		self::assertStringContainsString('settings/userexport/account', $html);
	}
}
