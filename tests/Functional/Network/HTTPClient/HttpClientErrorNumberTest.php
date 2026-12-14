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
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;

/**
 * Guzzle keeps the curl error number of a failed transfer in the handler context, not in the exception code.
 */
class HttpClientErrorNumberTest extends MockedTestCase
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

	private function failWith(callable $exception): void
	{
		$this->httpRequestHandler->setHandler(fn (RequestInterface $request): PromiseInterface => Create::rejectionFor($exception($request)));
	}

	public function testTimeoutIsReported(): void
	{
		$this->failWith(fn (RequestInterface $request): ConnectException => new ConnectException('cURL error 28: Operation timed out', $request, null, ['errno' => CURLE_OPERATION_TIMEDOUT]));

		$result = DI::httpClient()->get(self::URL);

		self::assertFalse($result->isSuccess());
		self::assertTrue($result->isTimeout());
		self::assertSame(CURLE_OPERATION_TIMEDOUT, $result->getErrorNumber());
	}

	public function testRefusedConnectionIsNoTimeout(): void
	{
		$this->failWith(fn (RequestInterface $request): ConnectException => new ConnectException('cURL error 7: Failed to connect', $request, null, ['errno' => CURLE_COULDNT_CONNECT]));

		$result = DI::httpClient()->get(self::URL);

		self::assertFalse($result->isSuccess());
		self::assertFalse($result->isTimeout());
		self::assertSame(CURLE_COULDNT_CONNECT, $result->getErrorNumber());
	}

	public function testErrorNumberOfARequestException(): void
	{
		$this->failWith(fn (RequestInterface $request): RequestException => new RequestException('cURL error 56: Recv failure', $request, null, new \RuntimeException('reset'), ['errno' => CURLE_RECV_ERROR]));

		$result = DI::httpClient()->get(self::URL);

		self::assertFalse($result->isSuccess());
		self::assertSame(CURLE_RECV_ERROR, $result->getErrorNumber());
	}
}
