<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Network\HTTPClient;

use Friendica\DI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RedirectMiddleware;

class RedirectHistoryTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// IP hosts: the HTTP client drops unresolvable host names before the mock handler.
	private const URL = 'https://192.0.2.10/start';

	private const TARGET = 'https://192.0.2.20/target';

	private const CLAIMED = [
		RedirectMiddleware::HISTORY_HEADER        => 'https://192.0.2.30/claimed',
		RedirectMiddleware::STATUS_HISTORY_HEADER => '301',
	];

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	public function testRedirectUrlIsTheRequestedTarget(): void
	{
		$this->httpRequestHandler->setHandler(new MockHandler([
			new Response(302, ['Location' => self::TARGET] + self::CLAIMED),
			new Response(200, self::CLAIMED),
		]));

		$result = DI::httpClient()->get(self::URL);

		self::assertTrue($result->isRedirectUrl());
		self::assertSame(self::TARGET, $result->getRedirectUrl());
		self::assertFalse($result->redirectIsPermanent());
	}

	public function testRemoteServerCannotClaimARedirect(): void
	{
		$this->httpRequestHandler->setHandler(new MockHandler([new Response(200, self::CLAIMED)]));

		$result = DI::httpClient()->get(self::URL);

		self::assertFalse($result->isRedirectUrl());
		self::assertSame('', $result->getRedirectUrl());
		self::assertFalse($result->redirectIsPermanent());
	}
}
