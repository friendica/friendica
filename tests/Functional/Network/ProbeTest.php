<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Network;

use Friendica\Domain\Contact\Probe;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;

class ProbeTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
	}

	protected function tearDown(): void
	{
		(new \ReflectionProperty(Probe::class, 'isTimeout'))->setValue(null, false);

		$this->tearDownHandler();

		parent::tearDown();
	}

	/**
	 * A timeout of an earlier probe in the same process must not end a later webfinger lookup.
	 */
	public function testWebfingerIgnoresTimeoutOfAnEarlierProbe(): void
	{
		(new \ReflectionProperty(Probe::class, 'isTimeout'))->setValue(null, true);

		$jrd = json_encode([
			'subject' => 'acct:alice@mastodon.social',
			'links'   => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => 'https://mastodon.social/users/alice']],
		]);
		$this->httpRequestHandler->setHandler(new MockHandler([new Response(200, ['Content-Type' => 'application/jrd+json'], $jrd)]));

		$webfinger = Probe::getWebfingerArray('alice@mastodon.social', false);

		self::assertSame('alice@mastodon.social', $webfinger['addr'] ?? null);
	}
}
