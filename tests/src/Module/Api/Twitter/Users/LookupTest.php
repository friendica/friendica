<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Module\Api\Twitter\Users;

use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Delivery\Module\Api\Twitter\Users\Lookup;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Test\ApiTestCase;

class LookupTest extends ApiTestCase
{
	/**
	 * Test the api_users_lookup() function.
	 *
	 * @return void
	 */
	public function testApiUsersLookup(): void
	{
		$this->expectException(NotFoundException::class);

		// @phpstan-ignore method.deprecated
		(new Lookup(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), []))
			->run($this->httpExceptionMock);
	}

	/**
	 * Test the api_users_lookup() function with an user ID.
	 *
	 * @return void
	 */
	public function testApiUsersLookupWithUserId(): void
	{
		// @todo: This call is needed for this test
		Renderer::registerTemplateEngine(\Friendica\Base\Render\FriendicaSmartyEngine::class);

		// @phpstan-ignore method.deprecated
		$response = (new Lookup(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), []))
			->run($this->httpExceptionMock, [
				'user_id' => static::OTHER_USER['id'],
			]);

		$json = $this->toJson($response);

		self::assertOtherUser($json[0]);
	}
}
