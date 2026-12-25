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

	public function testWebfingerSelfLinkCannotNameAnActorOnADifferentHost(): void
	{
		$victim = 'https://192.0.2.20/users/bob';

		// The attacker controls the webfinger on 192.0.2.30 and makes its self link point to the victim on 192.0.2.20.
		$this->httpRequestHandler->setHandler(function (RequestInterface $request): PromiseInterface {
			$uri = (string) $request->getUri();
			if (str_contains($uri, '192.0.2.30') && str_contains($uri, 'webfinger')) {
				return Create::promiseFor(new Response(200, ['Content-Type' => 'application/jrd+json'], (string) json_encode([
					'subject' => 'acct:attacker@192.0.2.30',
					'links'   => [
						['rel' => 'self', 'type' => 'application/activity+json', 'href' => 'https://192.0.2.20/users/bob'],
						['rel' => 'http://ostatus.org/schema/1.0/subscribe', 'template' => 'https://192.0.2.30/phish?uri={uri}'],
					],
				])));
			}
			if ($uri === 'https://192.0.2.20/users/bob') {
				return Create::promiseFor(new Response(200, ['Content-Type' => 'application/activity+json'], (string) json_encode([
					'@context'          => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
					'id'                => 'https://192.0.2.20/users/bob',
					'url'               => 'https://192.0.2.20/users/bob',
					'type'              => 'Person',
					'preferredUsername' => 'bob',
					'inbox'             => 'https://192.0.2.20/users/bob/inbox',
					'publicKey'         => ['id' => 'https://192.0.2.20/users/bob#main-key', 'owner' => 'https://192.0.2.20/users/bob', 'publicKeyPem' => 'bob-key'],
				])));
			}
			return Create::promiseFor(new Response(404));
		});

		APContact::getByURL('https://192.0.2.30/users/attacker');

		self::assertSame('', $this->storedField($victim, 'addr'), 'the attacker addr must not be stored for the victim');
		self::assertSame('', $this->storedField($victim, 'subscribe'), 'the attacker subscribe must not be stored for the victim');
		self::assertSame('', $this->storedField($victim, 'baseurl'), 'the attacker baseurl must not be stored for the victim');
	}

	private function storedField(string $url, string $field): string
	{
		return DBA::selectFirst('apcontact', [$field], ['url' => $url])[$field] ?? '';
	}
}
