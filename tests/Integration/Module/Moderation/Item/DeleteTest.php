<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Moderation\Item;

use Friendica\Delivery\Http\Router;
use Friendica\Delivery\Module\BaseModule;
use Friendica\DI;
use Friendica\Delivery\Module\Moderation\Item\Delete;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;

class DeleteTest extends FixtureTestCase
{
	private const USER_ID = 1042; // Local user from api.fixture.php.

	private array $originalRequest;

	protected function setUp(): void
	{
		parent::setUp();
		$this->useHttpMethod(Router::POST);
		$this->originalRequest = $_REQUEST;
	}

	protected function tearDown(): void
	{
		$_REQUEST = $this->originalRequest;
		parent::tearDown();
	}

	private function login(bool $moderator): void
	{
		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::USER_ID);
		DI::config()->set('system', 'moderator_users', $moderator ? (string) self::USER_ID : '');
	}

	/** @param array<string, string> $body */
	private function post(array $body): void
	{
		$_REQUEST = $body;

		$module = DI::getDice()->create(Delete::class, [[], []]);

		try {
			$module->handleRequest((new ServerRequest(Router::POST, DI::baseUrl() . '/moderation/item/delete'))->withParsedBody($body));
		} catch (FoundException) {
			// Every outcome ends with a redirect.
		}
	}

	/** @return array<string, string> */
	private function form(string $guid): array
	{
		return [
			'deleteitemguid'         => $guid,
			'page_deleteitem_submit' => '1',
			'form_security_token'    => BaseModule::getFormSecurityToken('moderation_deleteitem'),
		];
	}

	public function testGuidDeletesTheItemAndItsPublicCopy(): void
	{
		$this->login(true);

		$this->post($this->form('3'));

		self::assertTrue(DI::dba()->exists('post-user', ['id' => 1503, 'deleted' => true]));
		self::assertTrue(DI::dba()->exists('post-user', ['id' => 1509, 'deleted' => true]));
		self::assertFalse(DI::dba()->exists('post-user', ['uri-id' => 20006, 'deleted' => true]));
	}

	public function testDisplayUrlIsReducedToTheGuid(): void
	{
		$this->login(true);

		$this->post($this->form(DI::baseUrl() . '/display/3'));

		self::assertTrue(DI::dba()->exists('post-user', ['id' => 1503, 'deleted' => true]));
	}

	public function testWrongTokenDeletesNothing(): void
	{
		$this->login(true);

		$this->post(['form_security_token' => 'invalid'] + $this->form('3'));

		self::assertFalse(DI::dba()->exists('post-user', ['deleted' => true]));
	}

	public function testNonModeratorIsRejected(): void
	{
		$this->login(false);

		$this->expectException(ForbiddenException::class);

		$this->post($this->form('3'));
	}
}
