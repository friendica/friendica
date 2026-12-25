<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Moderation;

use Friendica\Base\Render\Renderer;
use Friendica\Base\Event\ModerationUsersTabsEvent;
use Friendica\Delivery\Module\Moderation\Users\Active;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;

final class UsersTabsEventTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
	}

	private function tabs(string $selectedTab): string
	{
		$module = $this->dice->create(Active::class, [[]]);

		return (new \ReflectionMethod($module, 'getTabsHTML'))->invoke($module, $selectedTab);
	}

	public function testTheEventGetsTheTabsAndTheSelectedTab(): void
	{
		$dispatched = [];

		$this->listenTo(ModerationUsersTabsEvent::NAME, function (ModerationUsersTabsEvent $event) use (&$dispatched): void {
			$dispatched = [$event->getSelectedTab(), array_column($event->getTabsArray(), 'url')];
		});

		$this->tabs('active');

		$this->assertSame('active', $dispatched[0]);
		$this->assertContains('moderation/users', $dispatched[1]);
	}

	public function testAnAddonCanAddATab(): void
	{
		$this->listenTo(ModerationUsersTabsEvent::NAME, function (ModerationUsersTabsEvent $event): void {
			$tabs   = $event->getTabsArray();
			$tabs[] = ['label' => 'Addon tab', 'url' => 'moderation/users/addon', 'sel' => '', 'title' => 'Tab of an addon', 'id' => 'admin-users-addon', 'accesskey' => 'x'];

			$event->setTabsArray($tabs);
		});

		$html = $this->tabs('all');

		$this->assertStringContainsString('moderation/users/addon', $html);
		$this->assertStringContainsString('Addon tab', $html);
	}
}
