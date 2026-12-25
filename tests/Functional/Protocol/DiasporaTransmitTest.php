<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Delivery\Protocol\Diaspora;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Base\Util\DateTimeFormat;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;

class DiasporaTransmitTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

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
	 * One slow delivery doesn't mark the whole server as failed, deliveries to all its contacts would be skipped.
	 */
	public function testTimeoutDoesNotMarkTheServerAsFailed(): void
	{
		DI::config()->set('system', 'diaspora_enabled', true);
		DBA::insert('gserver', ['url' => 'https://mastodon.social', 'nurl' => 'http://mastodon.social', 'failed' => false, 'created' => DateTimeFormat::utcNow()]);
		$gsid = DBA::lastInsertId();

		$this->httpRequestHandler->setHandler(fn (RequestInterface $request): PromiseInterface => Create::rejectionFor(
			new ConnectException('cURL error 28: Operation timed out', $request, null, ['errno' => CURLE_OPERATION_TIMEDOUT]),
		));

		$contact = ['id' => 0, 'gsid' => $gsid, 'addr' => 'alice@mastodon.social', 'notify' => 'https://mastodon.social/receive/users/alice', 'batch' => ''];
		(new \ReflectionMethod(Diaspora::class, 'transmit'))->invoke(null, $contact, '{}', false);

		self::assertFalse((bool) DBA::selectFirst('gserver', ['failed'], ['id' => $gsid])['failed']);
	}
}
