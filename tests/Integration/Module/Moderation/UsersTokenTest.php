<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Moderation;

use Friendica\Delivery\Http\Router;
use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Delivery\Module\Moderation\Users\Active;
use Friendica\Delivery\Module\Moderation\Users\Index;
use Friendica\Base\Network\HTTPException\FoundException;
use Friendica\Base\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;

/**
 * A failing form security token check in the user moderation has to redirect instead of ending in a server error.
 */
class UsersTokenTest extends FixtureTestCase
{
	private const MODERATOR_ID = 1042; // Local user from api.fixture.php.
	private const TARGET_ID    = 1043;

	private array $originalRequest;

	protected function setUp(): void
	{
		parent::setUp();
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		$this->originalRequest = $_REQUEST;

		DI::userSession()->set('authenticated', true);
		DI::userSession()->set('uid', self::MODERATOR_ID);
		DI::config()->set('system', 'moderator_users', (string) self::MODERATOR_ID);

		DI::dba()->insert('user', ['uid' => self::TARGET_ID, 'username' => 'Target', 'nickname' => 'target', 'verified' => true]);
	}

	protected function tearDown(): void
	{
		$_REQUEST = $this->originalRequest;
		parent::tearDown();
	}

	private function isUntouched(): bool
	{
		return DI::dba()->exists('user', ['uid' => self::TARGET_ID, 'blocked' => false, 'account_removed' => false]);
	}

	public function testPostOnActiveUsersWithInvalidTokenRedirects(): void
	{
		$this->useHttpMethod(Router::POST);

		$body     = ['user' => [self::TARGET_ID], 'page_users_block' => 'Block', 'form_security_token' => 'invalid'];
		$_REQUEST = $body;

		try {
			DI::getDice()->create(Active::class, [[], []])
				->handleRequest((new ServerRequest(Router::POST, DI::baseUrl() . '/moderation/users/active'))->withParsedBody($body));
			self::fail('Expected a redirect');
		} catch (FoundException) {
			self::assertTrue($this->isUntouched());
		}
	}

	public function testDeleteLinkWithInvalidTokenRedirects(): void
	{
		$_REQUEST = ['t' => 'invalid'];

		try {
			DI::getDice()->create(Index::class, [[], ['action' => 'delete', 'uid' => (string) self::TARGET_ID]])
				->handleRequest((new ServerRequest(Router::GET, DI::baseUrl() . '/moderation/users/delete/' . self::TARGET_ID))->withQueryParams($_REQUEST));
			self::fail('Expected a redirect');
		} catch (FoundException) {
			self::assertTrue($this->isUntouched());
		}
	}
}
