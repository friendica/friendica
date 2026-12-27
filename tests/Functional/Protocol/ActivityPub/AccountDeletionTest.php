<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\ItemURI;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\JsonLD;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

class AccountDeletionTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// IP host: the HTTP client drops unresolvable host names before the mock handler.
	private const ACTOR = 'https://192.0.2.10/users/alice';

	private const ALIAS = self::ACTOR . '/';

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);

		DBA::insert('apcontact', [
			'url'     => self::ACTOR,
			'uri-id'  => ItemURI::getIdByURI(self::ACTOR),
			'type'    => 'Person',
			'alias'   => self::ALIAS,
			'inbox'   => self::ACTOR . '/inbox',
			'pubkey'  => 'key',
			'updated' => DateTimeFormat::utcNow(),
		]);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	private function isDeletionTrusted(string $url = self::ACTOR): bool
	{
		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => $url . '#delete',
			'type'     => 'Delete',
			'actor'    => $url,
			'to'       => ['https://www.w3.org/ns/activitystreams#Public'],
			'object'   => ['id' => $url, 'type' => 'Person'],
		]);

		$trustSource = false;
		Receiver::prepareObjectData($activity, 0, true, $trustSource);

		return $trustSource;
	}

	/**
	 * @return array<string, array{int, bool}>
	 */
	public static function dataStatus(): array
	{
		return [
			'gone'              => [410, true],
			'not found'         => [404, true],
			'unauthorized'      => [401, false],
			'too many requests' => [429, false],
			'server error'      => [503, false],
		];
	}

	#[DataProvider('dataStatus')]
	public function testDeletionDependsOnTheStatusOfTheAccount(int $status, bool $expected): void
	{
		$this->httpRequestHandler->setHandler(static fn (): PromiseInterface => Create::promiseFor(new Response($status)));

		self::assertSame($expected, $this->isDeletionTrusted());
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function dataGoneBody(): array
	{
		return [
			'text' => ['gone'],
			'json' => ['{"error":"Gone"}'],
		];
	}

	#[DataProvider('dataGoneBody')]
	public function testDeletionIsNotConfirmedByAnotherHost(string $body): void
	{
		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => Create::promiseFor((string) $request->getUri() === self::ACTOR
			? new Response(302, ['Location' => 'https://192.0.2.20/'])
			: new Response(410, [], $body)));

		self::assertFalse($this->isDeletionTrusted());
		self::assertSame('Person', DBA::selectFirst('apcontact', ['type'], ['url' => self::ACTOR])['type']);
	}

	public function testStatusOfAnAliasDoesNotConfirmTheDeletion(): void
	{
		$this->httpRequestHandler->setHandler(static fn (): PromiseInterface => Create::promiseFor(new Response(404)));

		self::assertFalse($this->isDeletionTrusted(self::ALIAS));
	}

	public function testDeletionNeedsAnAnswer(): void
	{
		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => Create::rejectionFor(new ConnectException('Connection refused', $request)));

		self::assertFalse($this->isDeletionTrusted());
	}

	/**
	 * @return array<string, array{array<string, mixed>, bool}>
	 */
	public static function dataProfile(): array
	{
		return [
			'active'    => [[], false],
			'suspended' => [['suspended' => true], true],
		];
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	#[DataProvider('dataProfile')]
	public function testDeletionDependsOnTheProfile(array $fields, bool $expected): void
	{
		$profile = $fields + [
			'@context'          => ['https://www.w3.org/ns/activitystreams', ['toot' => 'http://joinmastodon.org/ns#', 'suspended' => 'toot:suspended']],
			'id'                => self::ACTOR,
			'type'              => 'Person',
			'preferredUsername' => 'alice',
			'inbox'             => self::ACTOR . '/inbox',
		];

		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => Create::promiseFor((string) $request->getUri() === self::ACTOR
			? new Response(200, ['Content-Type' => 'application/activity+json'], json_encode($profile))
			: new Response(404)));

		self::assertSame($expected, $this->isDeletionTrusted());
	}
}
