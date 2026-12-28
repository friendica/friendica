<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\APContact;
use Friendica\Model\ItemURI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\DateTimeFormat;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

class APContactTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// IP host: the HTTP client drops unresolvable host names before the mock handler.
	private const URL = 'https://192.0.2.10/users/alice';

	/** @var array<int, array<string, mixed>> */
	private array $requests = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);
		$this->httpRequestHandler->push(Middleware::history($this->requests));

		DBA::insert('apcontact', [
			'url'     => self::URL,
			'uri-id'  => ItemURI::getIdByURI(self::URL),
			'type'    => 'Person',
			'inbox'   => self::URL . '/inbox',
			'pubkey'  => 'key',
			'updated' => DateTimeFormat::utc('now - 2 months'),
		]);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	/**
	 * Answers the given URLs with a JSON document, everything else with 404
	 *
	 * @param array<string, array<string, mixed>> $documents
	 */
	private function serveDocuments(array $documents): void
	{
		$this->httpRequestHandler->setHandler(static function (RequestInterface $request) use ($documents): PromiseInterface {
			$document = $documents[(string) $request->getUri()] ?? null;

			return Create::promiseFor(is_null($document)
				? new Response(404)
				: new Response(200, ['Content-Type' => 'application/activity+json'], json_encode($document)));
		});
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function person(string $url, string $nick): array
	{
		return [
			'@context'          => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
			'id'                => $url,
			'type'              => 'Person',
			'preferredUsername' => $nick,
			'inbox'             => $url . '/inbox',
			'publicKey'         => ['id' => $url . '#main-key', 'owner' => $url, 'publicKeyPem' => $nick . '-key'],
		];
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function webfinger(string $addr, string $actor, string $subscribe): array
	{
		return [
			'subject' => 'acct:' . $addr,
			'links'   => [
				['rel' => 'self', 'type' => 'application/activity+json', 'href' => $actor],
				['rel' => 'http://ostatus.org/schema/1.0/subscribe', 'template' => $subscribe],
			],
		];
	}

	private static function webfingerUrl(string $host, string $resource): string
	{
		return 'https://' . $host . '/.well-known/webfinger?resource=' . urlencode($resource);
	}

	public function testAddressOnAnotherHostUsesTheWebfingerDataOfTheActor(): void
	{
		$address = 'https://192.0.2.20/@alice';

		$this->serveDocuments([
			self::webfingerUrl('192.0.2.20', $address)  => self::webfinger('alice@192.0.2.20', self::URL, 'https://192.0.2.20/follow?uri={uri}'),
			self::webfingerUrl('192.0.2.10', self::URL) => self::webfinger('alice@192.0.2.10', self::URL, 'https://192.0.2.10/follow?uri={uri}'),
			self::URL                                   => self::person(self::URL, 'alice'),
		]);

		$apcontact = APContact::getByURL($address);

		self::assertSame(self::URL, $apcontact['url']);
		self::assertSame('alice@192.0.2.10', $apcontact['addr']);
		self::assertSame('https://192.0.2.10', $apcontact['baseurl']);
		self::assertSame('https://192.0.2.10/follow?uri={uri}', $apcontact['subscribe']);
	}

	public function testUnconfirmedWebfingerDataIsNotStored(): void
	{
		$address = 'https://192.0.2.20/@alice';

		$this->serveDocuments([
			self::webfingerUrl('192.0.2.20', $address) => self::webfinger('alice@192.0.2.20', self::URL, 'https://192.0.2.20/follow?uri={uri}'),
			self::URL                                  => self::person(self::URL, 'alice'),
		]);

		$apcontact = APContact::getByURL($address);

		self::assertSame(self::URL, $apcontact['url']);
		self::assertSame('', $apcontact['addr']);
		self::assertNull($apcontact['subscribe']);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function dataInvalidActor(): array
	{
		return [
			'empty'              => [''],
			'invalid port'       => ['alice@192.0.2.10:99999'],
			'url, invalid port'  => ['https://192.0.2.10:99999/users/alice'],
			'unsupported scheme' => ['ftp://192.0.2.10/users/alice'],
		];
	}

	#[DataProvider('dataInvalidActor')]
	public function testWebfingerDataWithInvalidActorIsIgnored(string $actor): void
	{
		$address = 'https://192.0.2.20/@alice';

		$this->serveDocuments([self::webfingerUrl('192.0.2.20', $address) => self::webfinger('alice@192.0.2.20', $actor, 'https://192.0.2.20/follow?uri={uri}')]);

		self::assertSame([], APContact::getByURL($address));
	}

	public function testAddressOnTheHostOfTheActorNeedsOneWebfingerRequest(): void
	{
		$address = 'https://192.0.2.10/@alice';

		$this->serveDocuments([
			self::webfingerUrl('192.0.2.10', $address) => self::webfinger('alice@192.0.2.10', self::URL, 'https://192.0.2.10/follow?uri={uri}'),
			self::URL                                  => self::person(self::URL, 'alice'),
		]);

		$apcontact = APContact::getByURL($address);

		self::assertSame('alice@192.0.2.10', $apcontact['addr']);
		self::assertSame('https://192.0.2.10/follow?uri={uri}', $apcontact['subscribe']);
		self::assertCount(1, array_filter($this->requests, static fn (array $request): bool => str_contains((string) $request['request']->getUri(), 'webfinger')));
	}

	public function testSeveralIconsDoNotAffectOtherContacts(): void
	{
		$url = 'https://192.0.2.20/users/bob';

		$this->serveDocuments([$url => self::person($url, 'bob') + ['icon' => [
			['type' => 'Image', 'url' => 'https://192.0.2.20/small.png', 'width' => 80, 'height' => 80],
			['type' => 'Image', 'url' => self::URL, 'width' => 300, 'height' => 300],
		]]]);

		$apcontact = APContact::getByURL($url);

		self::assertSame(self::URL, $apcontact['photo']);
		self::assertTrue(DBA::exists('apcontact', ['url' => self::URL]));
	}
}
