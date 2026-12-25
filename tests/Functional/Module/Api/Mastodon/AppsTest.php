<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Api\Mastodon;

use Friendica\Delivery\Http\Router;
use Friendica\Base\App\EarlyExitException;
use Friendica\DI;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\Api\Mastodon\Apps;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;

final class AppsTest extends FixtureTestCase
{
	public function testGranularScopesAreRegisteredByTheirPrefix(): void
	{
		$this->useHttpMethod(Router::POST);

		$response = new ApiResponse(DI::l10n(), DI::args(), DI::logger(), DI::baseUrl(), DI::twitterUser(), DI::config());
		$module   = new Apps(DI::mstdnError(), DI::appHelper(), DI::l10n(), DI::baseUrl(), DI::args(), DI::logger(), DI::profiler(), $response, []);

		try {
			$module->handleRequest((new ServerRequest('POST', 'https://friendica.local/api/v1/apps'))->withParsedBody([
				'client_name'   => 'Scope test client',
				'redirect_uris' => 'https://client.example/callback',
				'scopes'        => 'read write:follows',
			]));
			self::fail('The application was not returned');
		} catch (EarlyExitException $e) {
			self::assertSame(200, $e->getResponse()->getStatusCode());
		}

		$application = DI::dba()->selectFirst('application', ['read', 'write', 'follow', 'push'], ['name' => 'Scope test client']);
		self::assertEquals(['read' => 1, 'write' => 1, 'follow' => 0, 'push' => 0], $application);
	}
}
