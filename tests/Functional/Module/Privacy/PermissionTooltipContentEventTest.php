<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Privacy;

use Friendica\Base\App\EarlyExitException;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Base\Event\PermissionTooltipContentEvent;
use Friendica\Domain\Post\Item;
use Friendica\Delivery\Module\Privacy\PermissionTooltip;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\ListensToEventsTrait;

final class PermissionTooltipContentEventTest extends FixtureTestCase
{
	use ListensToEventsTrait;

	/** Public post of the fixture, id of the table `post-user` */
	private const POST_ID = 1501;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', 1042);

		// The post of the fixture has no permission set
		DI::dba()->insert('permissionset', ['uid' => 1042, 'allow_cid' => '', 'allow_gid' => '', 'deny_cid' => '', 'deny_gid' => '']);
		DI::dba()->update('post-user', ['psid' => DI::dba()->lastInsertId()], ['id' => self::POST_ID]);
	}

	private function tooltip(string $type, int $id): string
	{
		$module = $this->dice->create(PermissionTooltip::class, [[], ['type' => $type, 'id' => (string) $id]]);

		try {
			(new \ReflectionMethod($module, 'rawContent'))->invoke($module, []);
		} catch (EarlyExitException $e) {
			return (string) $e->getResponse()->getBody();
		}

		$this->fail('Expected EarlyExitException');
	}

	public function testTheEventGetsTheModelOfThePost(): void
	{
		$model = null;

		$this->listenTo(PermissionTooltipContentEvent::NAME, function (PermissionTooltipContentEvent $event) use (&$model): void {
			$model = $event->getModelArray();
		});

		$html = $this->tooltip('item', self::POST_ID);

		$this->assertSame(1042, $model['uid']);
		$this->assertSame(Item::PUBLIC, $model['private']);
		$this->assertStringContainsString('Public', $html);
	}

	public function testAnAddonCanChangeThePrivacyOfTheModel(): void
	{
		$this->listenTo(PermissionTooltipContentEvent::NAME, function (PermissionTooltipContentEvent $event): void {
			$model            = $event->getModelArray();
			$model['private'] = Item::UNLISTED;

			$event->setModelArray($model);
		});

		$html = $this->tooltip('item', self::POST_ID);

		$this->assertStringContainsString('Unlisted', $html);
		$this->assertStringNotContainsString('Public', $html);
	}

	public function testAWrongTypeDoesNotDispatchTheEvent(): void
	{
		$dispatched = false;

		$this->listenTo(PermissionTooltipContentEvent::NAME, function () use (&$dispatched): void {
			$dispatched = true;
		});

		try {
			$this->tooltip('unknown', self::POST_ID);
			$this->fail('A wrong type is expected to throw');
		} catch (BadRequestException) {
		}

		$this->assertFalse($dispatched);
	}
}
