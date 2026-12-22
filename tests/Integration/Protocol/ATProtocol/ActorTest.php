<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ATProtocol;

use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Network\HTTPClient\Response\CurlResult;
use Friendica\Protocol\ATProtocol;
use Friendica\Protocol\ATProtocol\Actor;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;

class ActorTest extends FixtureTestCase
{
	private const UID   = 1042;
	private const PDS   = 'https://pds.example';
	private const ALICE = 'did:plc:alice';
	private const BOB   = 'did:plc:bob';

	protected function setUp(): void
	{
		parent::setUp();

		DI::pConfig()->set(self::UID, 'bluesky', 'did', 'did:plc:me');
		DI::pConfig()->set(self::UID, 'bluesky', 'pds', self::PDS);

		foreach ([self::ALICE => Contact::FRIEND, self::BOB => Contact::SHARING] as $did => $rel) {
			DBA::insert('contact', ['uid' => self::UID, 'network' => Protocol::ATPROTO, 'url' => $did, 'nurl' => $did, 'rel' => $rel]);
		}
	}

	private static function page(array $body, int $status = 200): CurlResult
	{
		return new CurlResult(new NullLogger(), self::PDS, json_encode($body, JSON_THROW_ON_ERROR), ['http_code' => $status]);
	}

	private function syncContacts(CurlResult ...$pages): array
	{
		$client = $this->createStub(ICanSendHttpRequests::class);
		$client->method('get')->willReturn(...array_values($pages));
		$protocol = new ATProtocol(new NullLogger(), DI::dba(), DI::config(), DI::pConfig(), $client);
		$actor    = new Actor(new NullLogger(), $protocol, DI::config());
		$actor->syncContacts(self::UID);

		$contacts = Contact::selectToArray(['url', 'rel'], ['uid' => self::UID, 'network' => Protocol::ATPROTO], ['order' => ['url']]);
		return array_map(intval(...), array_column($contacts, 'rel', 'url'));
	}

	public static function failedPages(): array
	{
		$offline     = CurlResult::createErrorCurl(new NullLogger(), self::PDS);
		$unavailable = self::page(['error' => 'Unavailable'], 503);
		$alice       = ['did' => self::ALICE];
		$follows     = self::page(['follows' => [$alice]]);
		$noFollowers = self::page(['followers' => []]);

		return [
			'follows connection failure'  => [$offline, $noFollowers],
			'followers API error'         => [$follows, $unavailable],
			'second follows page fails'   => [self::page(['follows' => [$alice], 'cursor' => 'next']), $unavailable, $noFollowers],
			'second followers page fails' => [$follows, self::page(['followers' => [$alice], 'cursor' => 'next']), $offline],
			'error with a list'           => [self::page(['follows' => []], 503), $noFollowers],
			'missing followers'           => [$follows, self::page(['message' => 'Unavailable'])],
			'invalid follows'             => [self::page(['follows' => (object) []]), $noFollowers],
		];
	}

	#[DataProvider('failedPages')]
	public function testIncompleteSyncPreservesRelationships(CurlResult ...$pages): void
	{
		self::assertSame([self::ALICE => Contact::FRIEND, self::BOB => Contact::SHARING], $this->syncContacts(...$pages));
	}

	public function testEmptyListsClearRelationships(): void
	{
		$relations = $this->syncContacts(self::page(['follows' => []]), self::page(['followers' => []]));

		self::assertSame([self::ALICE => Contact::NOTHING, self::BOB => Contact::NOTHING], $relations);
	}

	public function testEmptyFollowersKeepsOutgoingFollows(): void
	{
		$relations = $this->syncContacts(
			self::page(['follows' => [['did' => self::ALICE], ['did' => self::BOB]]]),
			self::page(['followers' => []]),
		);

		self::assertSame([self::ALICE => Contact::SHARING, self::BOB => Contact::SHARING], $relations);
	}

	public function testCompletePaginatedSyncUpdatesRelationships(): void
	{
		$relations = $this->syncContacts(
			self::page(['follows' => [['did' => self::ALICE]], 'cursor' => 'next']),
			self::page(['follows' => [['did' => self::BOB]]]),
			self::page(['followers' => [['did' => self::BOB]]]),
		);

		self::assertSame([self::ALICE => Contact::SHARING, self::BOB => Contact::FRIEND], $relations);
	}
}
