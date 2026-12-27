<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Notifications;

use Friendica\App\Arguments;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Module\Notifications\Notifications;
use Friendica\Module\Response;
use Friendica\Navigation\Notifications\Collection\FormattedNotifies;
use Friendica\Navigation\Notifications\Factory;
use Friendica\Navigation\Notifications\ValueObject;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

final class NotificationsTest extends FixtureTestCase
{
	/**
	 * @return array<string, array{label: string}>
	 */
	public static function dataLabels(): array
	{
		return [
			'like'         => ['label' => 'like'],
			'dislike'      => ['label' => 'dislike'],
			'attend'       => ['label' => 'attend'],
			'attendno'     => ['label' => 'attendno'],
			'attendmaybe'  => ['label' => 'attendmaybe'],
			'share'        => ['label' => 'share'],
			'friend'       => ['label' => 'friend'],
			'comment'      => ['label' => 'comment'],
			'post'         => ['label' => 'post'],
			'notification' => ['label' => 'notification'],
		];
	}

	#[DataProvider('dataLabels')]
	public function testEveryLabelIsRendered(string $label): void
	{
		$page = $this->homePage(new ValueObject\FormattedNotify($label, 'https://friendica.local/display/1', '', '', 'Text of the entry', '', '', false));

		self::assertStringContainsString('Text of the entry', $page);
		self::assertStringContainsString('href="https://friendica.local/display/1"', $page);
	}

	private function homePage(ValueObject\FormattedNotify $notification): string
	{
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		$notifications   = new FormattedNotifies();
		$notifications[] = $notification;

		$factory = $this->createStub(Factory\FormattedNotify::class);
		$factory->method('getHomeList')->willReturn($notifications);

		$session = $this->createStub(IHandleUserSessions::class);
		$session->method('getLocalUserId')->willReturn(42);

		$args = new Arguments('notifications/home', 'notifications/home', 'notifications', ['notifications', 'home'], 2);

		$module = new Notifications(DI::l10n(), DI::baseUrl(), $args, DI::logger(), DI::profiler(), new Response(), $factory, $session, []);

		return (string) $module->handleRequest(new ServerRequest('GET', 'https://friendica.local/notifications/home'))->getBody();
	}
}
