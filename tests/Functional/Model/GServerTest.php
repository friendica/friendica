<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Domain\Server\GServer;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

class GServerTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const URL = 'https://mastodon.social';

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
	}

	protected function tearDown(): void
	{
		$this->tearDownHandler();

		parent::tearDown();
	}

	/**
	 * A slow nodeinfo alone doesn't decide about the server, the other detection methods still run.
	 */
	public function testDetectionContinuesAfterNodeinfoTimeout(): void
	{
		$paths = [];
		$this->httpRequestHandler->setHandler(function (RequestInterface $request) use (&$paths): PromiseInterface {
			$paths[] = $request->getUri()->getPath();
			if ($request->getUri()->getPath() === '/.well-known/nodeinfo') {
				return Create::rejectionFor(new ConnectException('cURL error 28: Operation timed out', $request, null, ['errno' => CURLE_OPERATION_TIMEDOUT]));
			}
			if (in_array($request->getUri()->getPath(), ['', '/'])) {
				return Create::promiseFor(new Response(200, ['Content-Type' => 'text/html'], '<html><head><title>Server</title></head></html>'));
			}
			return Create::promiseFor(new Response(404));
		});

		GServer::check(self::URL, '', true);

		self::assertContains('/.well-known/x-nodeinfo2', $paths);
	}
}
