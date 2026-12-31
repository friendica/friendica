<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Model;

use Friendica\Core\Cache\Enum\Duration;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\APContact;
use Friendica\Model\ItemURI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\DateTimeFormat;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

class APContactTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// IP host: the HTTP client drops unresolvable host names before the mock handler.
	private const URL = 'https://192.0.2.10/users/alice';

	private const REMOTE_URL = 'https://192.0.2.20/users/bob';

	/** @var array<int, array<string, mixed>> */
	private array $requests = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);

		$this->httpRequestHandler->setHandler(new MockHandler(array_fill(0, 10, new Response(404))));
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

	public function testOutdatedContactIsNotRefetchedWhileRecentlyRequested(): void
	{
		DI::cache()->set('apcontact:' . ItemURI::getIdByURI(self::URL), 'previous request', Duration::FIVE_MINUTES);

		$apcontact = APContact::getByURL(self::URL);

		self::assertSame(self::URL, $apcontact['url']);
		self::assertSame([], $this->requests, 'No WebFinger or profile request within the repeat window.');
	}

	public function testOutdatedContactIsRefetched(): void
	{
		$apcontact = APContact::getByURL(self::URL);

		self::assertSame(self::URL, $apcontact['url']);
		self::assertNotSame([], $this->requests);
	}

	public function testRemoteProfileCannotClaimALocalUrl(): void
	{
		$remoteUrl = 'https://192.0.2.20/users/bob';
		$localUrl  = DI::baseUrl() . '/profile/alice';

		$body = json_encode([
			'@context'          => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
			'id'                => $localUrl,
			'url'               => $localUrl,
			'type'              => 'Person',
			'preferredUsername' => 'alice',
			'inbox'             => $remoteUrl . '/inbox',
			'publicKey'         => [
				'id'           => $localUrl . '#main-key',
				'owner'        => $localUrl,
				'publicKeyPem' => 'attacker-key',
			],
		]);

		$responses = [];
		for ($i = 0; $i < 12; $i++) {
			$responses[] = new Response(200, ['Content-Type' => 'application/activity+json'], $body);
		}

		$this->httpRequestHandler->setHandler(new MockHandler($responses));

		self::assertSame([], APContact::getByURL($remoteUrl));
		self::assertFalse(DBA::exists('apcontact', ['url' => $localUrl]));
	}

	public function testGeneratorWithoutUrlKeepsBaseurlFromWebfinger(): void
	{
		$baseurl = 'https://192.0.2.10';

		DBA::insert('gserver', ['url' => $baseurl, 'nurl' => 'http://192.0.2.10']);
		$gsid = DBA::lastInsertId();

		$webfinger = json_encode([
			'subject' => 'acct:alice@192.0.2.10',
			'links'   => [
				['rel' => 'self', 'type' => 'application/activity+json', 'href' => self::URL],
			],
		]);

		// Bonfire sends a generator without a url
		$profile = json_encode([
			'@context'          => 'https://www.w3.org/ns/activitystreams',
			'id'                => self::URL,
			'url'               => self::URL,
			'type'              => 'Group',
			'preferredUsername' => 'alice',
			'inbox'             => self::URL . '/inbox',
			'generator'         => ['type' => 'Application', 'name' => 'Bonfire'],
		]);

		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => Create::promiseFor(match ($request->getUri()->getPath()) {
			'/.well-known/webfinger' => new Response(200, ['Content-Type' => 'application/jrd+json'], $webfinger),
			'/users/alice'           => new Response(200, ['Content-Type' => 'application/activity+json'], $profile),
			default                  => new Response(404),
		}));

		$apcontact = APContact::getByURL(self::URL);

		self::assertSame('Bonfire', $apcontact['generator']);
		self::assertSame($baseurl, $apcontact['baseurl']);
		self::assertEquals($gsid, $apcontact['gsid']);
	}

	public function testRemoteProfileCannotClaimAForeignUrl(): void
	{
		$this->serve([
			self::REMOTE_URL                                                                   => $this->getProfile(self::URL, self::URL, 'attacker-key'),
			self::URL                                                                          => $this->getProfile(self::URL, self::URL, 'alice-key'),
			'https://192.0.2.20/.well-known/webfinger?resource=' . urlencode(self::REMOTE_URL) => [
				'subject' => 'acct:bob@192.0.2.20',
				'links'   => [
					['rel' => 'self', 'type' => 'application/activity+json', 'href' => self::REMOTE_URL],
					['rel' => 'http://ostatus.org/schema/1.0/subscribe', 'template' => 'https://192.0.2.20/follow?url={uri}'],
					['rel' => 'http://webfinger.net/rel/profile-page', 'type' => 'text/html', 'href' => 'https://192.0.2.20/@bob'],
				],
			],
		]);

		APContact::getByURL(self::REMOTE_URL);

		self::assertSame('alice-key', $this->getStoredField(self::URL, 'pubkey'));
		self::assertSame('', $this->getStoredField(self::URL, 'alias'));
		self::assertSame('', $this->getStoredField(self::URL, 'subscribe'));
	}

	public function testUnconfirmedForeignUrlIsRejected(): void
	{
		$this->serve([self::REMOTE_URL => $this->getProfile(self::URL, self::URL, 'attacker-key')]);

		self::assertSame([], APContact::getByURL(self::REMOTE_URL));
		self::assertSame('key', $this->getStoredField(self::URL, 'pubkey'));
	}

	public function testWebfingerOfTheAliasCannotChangeTheUrl(): void
	{
		$alias = 'https://192.0.2.20/@bob';

		$this->serve([
			self::REMOTE_URL                                                         => $this->getProfile(self::REMOTE_URL, $alias, 'bob-key'),
			'https://192.0.2.20/.well-known/webfinger?resource=' . urlencode($alias) => [
				'subject' => 'acct:bob@192.0.2.20',
				'links'   => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => self::URL]],
			],
		]);

		self::assertSame(self::REMOTE_URL, APContact::getByURL(self::REMOTE_URL)['url'] ?? '');
		self::assertSame('key', $this->getStoredField(self::URL, 'pubkey'));
		self::assertSame('', $this->getStoredField(self::REMOTE_URL, 'addr'));
		self::assertSame('', $this->getStoredField(self::REMOTE_URL, 'baseurl'));
	}

	public function testWebfingerOfTheAliasProvidesAddrAndBaseurl(): void
	{
		$alias = 'https://192.0.2.20/@bob';

		$this->serve([
			self::REMOTE_URL                                                         => $this->getProfile(self::REMOTE_URL, $alias, 'bob-key'),
			'https://192.0.2.20/.well-known/webfinger?resource=' . urlencode($alias) => [
				'subject' => 'acct:bob@192.0.2.20',
				'links'   => [['rel' => 'self', 'type' => 'application/activity+json', 'href' => self::REMOTE_URL]],
			],
		]);

		self::assertSame(self::REMOTE_URL, APContact::getByURL(self::REMOTE_URL)['url'] ?? '');
		self::assertSame('bob@192.0.2.20', $this->getStoredField(self::REMOTE_URL, 'addr'));
		self::assertSame('https://192.0.2.20', $this->getStoredField(self::REMOTE_URL, 'baseurl'));
	}

	public function testProfileIsFoundByADifferentAddress(): void
	{
		$alias   = 'https://192.0.2.20/@bob';
		$profile = $this->getProfile(self::REMOTE_URL, $alias, 'bob-key');

		$this->serve([$alias => $profile, self::REMOTE_URL => $profile]);

		self::assertSame(self::REMOTE_URL, APContact::getByURL($alias)['url'] ?? '');
		self::assertSame('bob-key', $this->getStoredField(self::REMOTE_URL, 'pubkey'));
	}

	/**
	 * @param array<string, array<string, mixed>> $documents Documents by their address, everything else is a 404
	 */
	private function serve(array $documents): void
	{
		$this->httpRequestHandler->setHandler(static function (RequestInterface $request) use ($documents): PromiseInterface {
			$document = $documents[(string) $request->getUri()] ?? null;

			return Create::promiseFor($document === null
				? new Response(404)
				: new Response(200, ['Content-Type' => 'application/activity+json'], json_encode($document)));
		});
	}

	/**
	 * @return array<string, mixed>
	 */
	private function getProfile(string $id, string $url, string $key): array
	{
		return [
			'@context'          => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
			'id'                => $id,
			'url'               => $url,
			'type'              => 'Person',
			'preferredUsername' => 'bob',
			'inbox'             => self::REMOTE_URL . '/inbox',
			'publicKey'         => ['id' => $id . '#main-key', 'owner' => $id, 'publicKeyPem' => $key],
		];
	}

	private function getStoredField(string $url, string $field): string
	{
		return DBA::selectFirst('apcontact', [$field], ['url' => $url])[$field] ?? '';
	}
}
