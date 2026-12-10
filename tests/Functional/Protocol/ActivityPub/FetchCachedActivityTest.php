<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\DI;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

class FetchCachedActivityTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// The remote servers are IP literals from TEST-NET-2, they need no DNS entry
	private const URL = 'https://198.51.100.1/objects/1';

	private const ID = 'https://198.51.100.2/objects/1';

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

	private static function note(string $id): Response
	{
		return new Response(200, ['Content-Type' => 'application/activity+json'], json_encode([
			'@context'     => 'https://www.w3.org/ns/activitystreams',
			'id'           => $id,
			'type'         => 'Note',
			'attributedTo' => 'https://' . parse_url($id, PHP_URL_HOST) . '/users/alice',
			'content'      => 'content',
		]));
	}

	public static function dataRefetch(): array
	{
		return [
			'same-system'  => [self::ID, self::ID],
			'other-system' => ['https://198.51.100.3/objects/1', null],
		];
	}

	#[DataProvider('dataRefetch')]
	public function testRefetchedDocumentHasToBelongToTheSystemOfTheId(string $refetchedId, ?string $expected): void
	{
		$mock = new MockHandler([self::note(self::ID), self::note($refetchedId)]);
		$this->httpRequestHandler->setHandler($mock);

		$object = Processor::fetchCachedActivity(self::URL, 0);

		self::assertSame(0, $mock->count());
		self::assertSame($expected, $object['id'] ?? null);
	}
}
