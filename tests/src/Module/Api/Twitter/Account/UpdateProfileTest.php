<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Module\Api\Twitter\Account;

use Friendica\Delivery\Http\Router;
use Friendica\DI;
use Friendica\Delivery\Module\Api\Twitter\Account\UpdateProfile;
use Friendica\Test\ApiTestCase;

class UpdateProfileTest extends ApiTestCase
{
	/**
	 * Test the api_account_update_profile() function.
	 */
	public function testApiAccountUpdateProfile(): void
	{
		$this->useHttpMethod(Router::POST);

		// @phpstan-ignore method.deprecated
		$response = (new UpdateProfile(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), DI::apiResponse(), [], ['extension' => 'json']))
			->run($this->httpExceptionMock, [
				'name'        => 'new_name',
				'description' => 'new_description',
			]);

		$json = $this->toJson($response);

		self::assertEquals('new_name', $json->name);
		self::assertEquals('new_description', $json->description);
	}
}
