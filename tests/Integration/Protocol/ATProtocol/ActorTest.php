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

	private array $cursors = [];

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

	private function syncContacts(bool $expected, CurlResult ...$pages): array
	{
		$client = $this->createMock(ICanSendHttpRequests::class);
		$client->expects(self::exactly(count($pages)))->method('get')->willReturnCallback(function (string $url) use (&$pages): CurlResult {
			parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
			$this->cursors[] = $query['cursor'] ?? '';
			return array_shift($pages);
		});
		$protocol = new ATProtocol(new NullLogger(), DI::dba(), DI::config(), DI::pConfig(), $client);
		$actor    = new Actor(new NullLogger(), $protocol, DI::config());
		self::assertSame($expected, $actor->syncContacts(self::UID));

		$contacts = Contact::selectToArray(['url', 'rel'], ['uid' => self::UID, 'network' => Protocol::ATPROTO], ['order' => ['url']]);
		return array_map(intval(...), array_column($contacts, 'rel', 'url'));
	}

	public static function failedPages(): array
	{
		$offline     = CurlResult::createErrorCurl(new NullLogger(), self::PDS);
		$unavailable = self::page(['error' => 'Unavailable'], 503);
		$alice       = ['did' => self::ALICE];
		$follows     = self::page(['follows' => [$alice]]);
		$next        = self::page(['follows' => [$alice], 'cursor' => 'next']);

		return [
			'follows connection failure'  => [$offline],
			'followers API error'         => [$follows, $unavailable],
			'second follows page fails'   => [$next, $unavailable],
			'second followers page fails' => [$follows, self::page(['followers' => [$alice], 'cursor' => 'next']), $offline],
			'error with a list'           => [self::page(['follows' => []], 503)],
			'missing followers'           => [$follows, self::page(['message' => 'Unavailable'])],
			'invalid follows'             => [self::page(['follows' => (object) []])],
			'missing profile DID'         => [self::page(['follows' => [['handle' => 'alice.example']]])],
			'invalid cursor'              => [self::page(['follows' => [], 'cursor' => []])],
			'repeated follows cursor'     => [$next, $next],
			'repeated followers cursor'   => [$follows, self::page(['followers' => [$alice], 'cursor' => 'same']), self::page(['followers' => [], 'cursor' => 'same'])],
			'cursor cycle'                => [$next, self::page(['follows' => [], 'cursor' => 'other']), $next],
		];
	}

	#[DataProvider('failedPages')]
	public function testIncompleteSyncPreservesRelationships(CurlResult ...$pages): void
	{
		self::assertSame([self::ALICE => Contact::FRIEND, self::BOB => Contact::SHARING], $this->syncContacts(false, ...$pages));
	}

	public function testConsecutiveEmptyPagesPreserveRelationships(): void
	{
		$pages = [self::page(['follows' => []])];
		for ($i = 1; $i <= 10; $i++) {
			$pages[] = self::page(['followers' => [], 'cursor' => (string) $i]);
		}

		self::assertSame([self::ALICE => Contact::FRIEND, self::BOB => Contact::SHARING], $this->syncContacts(false, ...$pages));
	}

	public function testNonEmptyPageResetsTheEmptyPageLimit(): void
	{
		// Nine empty pages on each side of a contact, then a terminal empty page.
		$pages = [];
		for ($i = 1; $i < 20; $i++) {
			$pages[] = self::page(['follows' => $i === 10 ? [['did' => self::ALICE]] : [], 'cursor' => (string) $i]);
		}
		$pages[] = self::page(['follows' => []]);
		$pages[] = self::page(['followers' => []]);

		self::assertSame([self::ALICE => Contact::SHARING, self::BOB => Contact::NOTHING], $this->syncContacts(true, ...$pages));
	}

	private static function continuingFollows(int $count): array
	{
		$pages = [];
		for ($i = 1; $i <= $count; $i++) {
			$pages[] = self::page(['follows' => [['did' => self::ALICE]], 'cursor' => (string) $i]);
		}

		return $pages;
	}

	public function testAdvancingCursorsStopAtThePageLimit(): void
	{
		$relations = $this->syncContacts(false, ...self::continuingFollows(1000));

		self::assertSame([self::ALICE => Contact::FRIEND, self::BOB => Contact::SHARING], $relations);
	}

	public function testFinalPageAtTheLimitCompletesTheList(): void
	{
		$pages   = self::continuingFollows(999);
		$pages[] = self::page(['follows' => [['did' => self::BOB]]]);
		$pages[] = self::page(['followers' => [['did' => self::BOB]]]);

		self::assertSame([self::ALICE => Contact::SHARING, self::BOB => Contact::FRIEND], $this->syncContacts(true, ...$pages));
	}

	public function testEmptyListsClearRelationships(): void
	{
		$relations = $this->syncContacts(true, self::page(['follows' => []]), self::page(['followers' => []]));

		self::assertSame([self::ALICE => Contact::NOTHING, self::BOB => Contact::NOTHING], $relations);
	}

	public function testEmptyFollowersKeepsOutgoingFollows(): void
	{
		$relations = $this->syncContacts(
			true,
			self::page(['follows' => [['did' => self::ALICE], ['did' => self::BOB]]]),
			self::page(['followers' => []]),
		);

		self::assertSame([self::ALICE => Contact::SHARING, self::BOB => Contact::SHARING], $relations);
	}

	public function testCompletePaginatedSyncUpdatesRelationships(): void
	{
		$relations = $this->syncContacts(
			true,
			self::page(['follows' => [['did' => self::ALICE]], 'cursor' => 'next']),
			self::page(['follows' => [['did' => self::BOB]]]),
			self::page(['followers' => [['did' => self::BOB]]]),
		);

		self::assertSame([self::ALICE => Contact::SHARING, self::BOB => Contact::FRIEND], $relations);
	}

	public function testEmptyPagesWithCursorsDoNotEndEitherList(): void
	{
		$relations = $this->syncContacts(
			true,
			self::page(['follows' => [['did' => self::ALICE]], 'cursor' => 'next']),
			self::page(['follows' => [], 'cursor' => '0']),
			self::page(['follows' => [['did' => self::BOB]]]),
			self::page(['followers' => [['did' => self::BOB]], 'cursor' => 'next']),
			self::page(['followers' => [], 'cursor' => '0']),
			self::page(['followers' => [['did' => self::ALICE]]]),
		);

		self::assertSame(['', 'next', '0', '', 'next', '0'], $this->cursors);
		self::assertSame([self::ALICE => Contact::FRIEND, self::BOB => Contact::FRIEND], $relations);
	}
}
