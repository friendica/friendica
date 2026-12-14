<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Profile;

use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Worker;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post\Delayed;
use Friendica\Module\Profile\Schedule;
use Friendica\Protocol\Activity;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use ReflectionMethod;

/**
 * The schedule page offers the edit link only where the composer can edit the post.
 */
final class ScheduleTest extends FixtureTestCase
{
	private const UID = 1042;

	// Public contact of the user in api.fixture.php
	private const PUBLIC_CONTACT = 3048;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		DI::session()->set('nickname', 'selfcontact');
	}

	private function addScheduledPost(int $preparation_mode): int
	{
		$item = [
			'uid'     => self::UID,
			'uri'     => 'https://friendica.local/objects/schedule-' . uniqid(),
			'gravity' => Item::GRAVITY_PARENT,
			'body'    => 'Scheduled body',
			'private' => Item::PUBLIC,
			// Set on every composer post, the rendering of the page needs them
			'network'     => Protocol::DFRN,
			'author-id'   => self::PUBLIC_CONTACT,
			'object-type' => Activity\ObjectType::NOTE,
			'sensitive'   => false,
		];

		$id = Delayed::add($item['uri'], $item, Worker::PRIORITY_HIGH, $preparation_mode, '2099-01-01 10:00:00');
		self::assertGreaterThan(0, $id);

		return $id;
	}

	private function content(string $theme): string
	{
		DI::appHelper()->setCurrentTheme($theme);
		$module = $this->dice->create(Schedule::class, [['REQUEST_URI' => '/profile/selfcontact/schedule'] + $_SERVER, ['nickname' => 'selfcontact']]);

		return (new ReflectionMethod($module, 'content'))->invoke($module, []);
	}

	public function testComposerPostHasEditLink(): void
	{
		$id = $this->addScheduledPost(Delayed::PREPARED_NO_HOOK);

		self::assertStringContainsString('href="compose?delayed=' . $id . '"', $this->content('frio'));
	}

	public function testApiPostHasNoEditLink(): void
	{
		$this->addScheduledPost(Delayed::PREPARED);

		self::assertStringNotContainsString('compose?delayed=', $this->content('frio'));
	}

	public function testThemeWithoutComposePageHasNoEditLink(): void
	{
		$this->addScheduledPost(Delayed::PREPARED_NO_HOOK);

		self::assertStringNotContainsString('compose?delayed=', $this->content('vier'));
	}
}
