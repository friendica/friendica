<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Item;

use Friendica\BaseModule;
use Friendica\Core\Event\EventDispatcher;
use Friendica\Core\Renderer;
use Friendica\Core\Worker;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Event\JotNetworksEvent;
use Friendica\Model\Item;
use Friendica\Model\Post\Delayed;
use Friendica\Module\Item\Compose;
use Friendica\Network\HTTPException\FoundException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use phpmock\phpunit\PHPMock;
use ReflectionMethod;

/**
 * The composer opens a scheduled post prefilled for editing.
 */
final class ComposeScheduledEditTest extends FixtureTestCase
{
	use PHPMock;

	private const UID = 1042;

	// Self contact of the user in api.fixture.php
	private const SELF_CONTACT = 3042;

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		DI::appHelper()->setCurrentTheme('frio');
	}

	protected function tearDown(): void
	{
		// The timezone is static and would leak into the following tests
		DateTimeFormat::setLocalTimeZone('UTC');

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private function addScheduledPost(array $fields = [], int $preparation_mode = Delayed::PREPARED_NO_HOOK): int
	{
		$item = array_merge([
			'uid'     => self::UID,
			'uri'     => 'https://friendica.local/objects/compose-' . uniqid(),
			'gravity' => Item::GRAVITY_PARENT,
			'body'    => 'Scheduled body',
		], $fields);

		$id = Delayed::add($item['uri'], $item, Worker::PRIORITY_HIGH, $preparation_mode, '2099-01-01 10:00:00');
		self::assertGreaterThan(0, $id);

		return $id;
	}

	private function content(int $delayed_id): string
	{
		$module = $this->dice->create(Compose::class, [['REQUEST_URI' => '/compose?delayed=' . $delayed_id] + $_SERVER, []]);

		return (new ReflectionMethod($module, 'content'))->invoke($module, ['delayed' => (string) $delayed_id]);
	}

	public function testFormIsPrefilledWithTheScheduledPost(): void
	{
		$id = $this->addScheduledPost([
			'title'           => 'Scheduled title',
			'content-warning' => 'Scheduled warning',
			'body'            => 'Scheduled body with typo',
			'location'        => 'Vienna',
			'file'            => '<catA><catB>',
			'language'        => json_encode(['de' => 1]),
			'sensitive'       => true,
		]);

		$html = $this->content($id);

		self::assertStringContainsString('Edit scheduled post', $html);
		self::assertStringContainsString('value="Scheduled title"', $html);
		self::assertMatchesRegularExpression('#name="summary"[^>]*(value="Scheduled warning"|>Scheduled warning<)#', $html);
		self::assertStringContainsString('>Scheduled body with typo</textarea>', $html);
		self::assertStringContainsString('value="Vienna"', $html);
		self::assertMatchesRegularExpression('#name="category"[^>]*value="catA,catB"#', $html);
		self::assertStringContainsString('<option value="de" selected', $html);
		self::assertMatchesRegularExpression('#id="id_sensitive"[^>]*checked#', $html);
		self::assertStringContainsString('value="2099-01-01 10:00"', $html);
		self::assertStringContainsString('name="delayed_id" value="' . $id . '"', $html);
		self::assertStringContainsString('name="form_security_token"', $html);
	}

	public function testPublicPostStaysPublicWhenTheUserDefaultIsRestricted(): void
	{
		DBA::update('user', ['allow_cid' => '<' . self::SELF_CONTACT . '>'], ['uid' => self::UID]);
		$id = $this->addScheduledPost();

		self::assertMatchesRegularExpression('#id="visibility-public-[^"]*" value="public"[^>]*checked#', $this->content($id));
	}

	public function testRestrictedPostKeepsItsAudience(): void
	{
		$id = $this->addScheduledPost(['allow_cid' => '<' . self::SELF_CONTACT . '>', 'private' => Item::PRIVATE]);

		self::assertMatchesRegularExpression('#id="visibility-custom-[^"]*" value="custom"[^>]*checked#', $this->content($id));
	}

	public function testSavingReturnsToTheSchedulePage(): void
	{
		DI::session()->set('nickname', 'selfcontact');
		$id = $this->addScheduledPost();

		$this->getFunctionMock('Friendica\Core', 'header')
			->expects(self::once())
			->with('Location: https://friendica.local/profile/selfcontact/schedule');

		$_REQUEST = [
			'delayed_id'          => (string) $id,
			'form_security_token' => BaseModule::getFormSecurityToken('compose_delayed'),
			'body'                => 'Fixed body',
			'scheduled_at'        => '2099-02-01 11:00',
		];

		$module = $this->dice->create(Compose::class, [['REQUEST_URI' => '/compose'] + $_SERVER, []]);

		try {
			(new ReflectionMethod($module, 'post'))->invoke($module, $_REQUEST);
			self::fail('Expected a redirect (FoundException)');
		} catch (FoundException) {
			// expected
		} finally {
			$_REQUEST = [];
		}

		self::assertFalse(DBA::exists('delayed-post', ['id' => $id]));
	}

	public function testScheduledTimeIsShownInTheUserTimezone(): void
	{
		DI::appHelper()->setTimeZone('Europe/Vienna');
		$id = $this->addScheduledPost();

		self::assertStringContainsString('value="2099-01-01 11:00"', $this->content($id));
	}

	public function testConnectorsKeepTheirScheduledState(): void
	{
		$eventDispatcher = DI::eventDispatcher();
		self::assertInstanceOf(EventDispatcher::class, $eventDispatcher);
		$eventDispatcher->addListener(JotNetworksEvent::NAME, function (JotNetworksEvent $event): void {
			$event->setJotnetsFields([
				['type' => 'checkbox', 'field' => ['connectora_enable', 'Post to A', false]],
				['type' => 'checkbox', 'field' => ['connectorb_enable', 'Post to B', true]],
			]);
		});
		$id = $this->addScheduledPost(['postopts' => 'connectora']);

		$html = $this->content($id);

		self::assertMatchesRegularExpression('#name="connectora_enable"[^>]*checked#', $html);
		self::assertDoesNotMatchRegularExpression('#name="connectorb_enable"[^>]*checked#', $html);
	}

	public function testPersonalNoteKeepsItsScheduledTime(): void
	{
		$id = $this->addScheduledPost(['post-type' => Item::PT_PERSONAL_NOTE]);

		$html = $this->content($id);

		self::assertStringContainsString('Edit scheduled post', $html);
		self::assertMatchesRegularExpression('#name="scheduled_at"[^>]*value="2099-01-01 10:00"#', $html);
	}

	public function testDraftIsNotTouchedWhileEditing(): void
	{
		self::assertStringContainsString('window.composeKeepsDraft = true;', $this->content($this->addScheduledPost()));
	}

	public function testUnknownScheduledPostIsNotFound(): void
	{
		$this->expectException(NotFoundException::class);

		$this->content(999999);
	}

	public function testApiScheduledPostIsNotFound(): void
	{
		$id = $this->addScheduledPost([], Delayed::PREPARED);

		$this->expectException(NotFoundException::class);

		$this->content($id);
	}

	public function testNewPostHasNoEditFields(): void
	{
		$module = $this->dice->create(Compose::class, [['REQUEST_URI' => '/compose'] + $_SERVER, []]);
		$html   = (new ReflectionMethod($module, 'content'))->invoke($module, []);

		self::assertStringNotContainsString('name="delayed_id"', $html);
		self::assertStringNotContainsString('Edit scheduled post', $html);
		self::assertStringContainsString('window.composeKeepsDraft = false;', $html);
	}

	public function testSensitiveCheckboxIsSubmittable(): void
	{
		$module = $this->dice->create(Compose::class, [['REQUEST_URI' => '/compose'] + $_SERVER, []]);
		$html   = (new ReflectionMethod($module, 'content'))->invoke($module, []);

		self::assertMatchesRegularExpression('#<input type="checkbox" name="sensitive" id="id_sensitive"#', $html);
	}
}
