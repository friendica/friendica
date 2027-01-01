<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Util;

use Dice\Dice;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Type\ArrayCache;
use Friendica\DI;
use Friendica\Model\APContact;
use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Util\BasePath;
use Friendica\Util\HTTPSignature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class HTTPSignatureTest extends TestCase
{
	private const ACTOR = 'https://remote.example/users/alice';

	private ICanSendHttpRequests&MockObject $httpClient;

	private ArrayCache $cache;

	private \DateTimeImmutable $now;

	/** @var (callable(): void)|null Runs whenever the clock is read */
	private $onClock = null;

	protected function setUp(): void
	{
		parent::setUp();

		$this->httpClient = $this->createMock(ICanSendHttpRequests::class);
		$this->cache      = new ArrayCache('localhost');
		$this->now        = new \DateTimeImmutable('2026-12-06 12:00:00');

		$clock = $this->createMock(ClockInterface::class);
		$clock->method('now')->willReturnCallback(function (): \DateTimeImmutable {
			if (is_callable($this->onClock)) {
				($this->onClock)();
			}
			return $this->now = $this->now->modify('+1 second');
		});

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			LoggerInterface::class      => new NullLogger(),
			ICanSendHttpRequests::class => $this->httpClient,
			ICanCache::class            => $this->cache,
			ClockInterface::class       => $clock,
			BasePath::class             => new BasePath(dirname(__DIR__, 3)),
			default                     => throw new \InvalidArgumentException('Unexpected DI::create() call for class: ' . $name),
		});

		DI::init($dice, true);
	}

	private static function publicKey(): string
	{
		return openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048]))['key'];
	}

	private function response(bool $success, string $body = '', string $contentType = 'application/activity+json', bool $gone = false, string $error = '', string $code = '', string $redirectUrl = ''): ICanHandleHttpResponses
	{
		$response = $this->createMock(ICanHandleHttpResponses::class);
		$response->method('isGone')->willReturn($gone);
		$response->method('isSuccess')->willReturn($success);
		$response->method('getReturnCode')->willReturn($code ?: ($gone ? '410' : ($success ? '200' : '500')));
		$response->method('getContentType')->willReturn($contentType);
		$response->method('getBodyString')->willReturn($body);
		$response->method('getError')->willReturn($error);
		$response->method('isRedirectUrl')->willReturn($redirectUrl !== '');
		$response->method('getRedirectUrl')->willReturn($redirectUrl);

		return $response;
	}

	private function actorDocument(string $id, string $pem): string
	{
		return json_encode([
			'@context'  => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
			'id'        => $id,
			'type'      => 'Person',
			'inbox'     => $id . '/inbox',
			'publicKey' => ['id' => $id . '#main-key', 'owner' => $id, 'publicKeyPem' => $pem],
		]);
	}

	private function fetchUnsignedKey(string $url, bool $followOwner = true): ?array
	{
		return (new \ReflectionMethod(HTTPSignature::class, 'fetchUnsignedKey'))->invoke(null, $url, $followOwner);
	}

	public function testActorDocumentReturnsItsKey(): void
	{
		$pem = self::publicKey();
		$this->httpClient->method('get')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, $pem)));

		$key = $this->fetchUnsignedKey(self::ACTOR . '#main-key');

		self::assertSame(self::ACTOR, $key['url']);
		self::assertSame(trim($pem), $key['pubkey']);
		self::assertSame('Person', $key['type']);
	}

	/**
	 * GoToSocial serves the actor document under the key id path.
	 */
	public function testKeyIdPathServingTheActorDocument(): void
	{
		$pem = self::publicKey();
		$this->httpClient->method('get')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, $pem)));

		$key = $this->fetchUnsignedKey(self::ACTOR . '/main-key');

		self::assertSame(self::ACTOR, $key['url']);
		self::assertSame(trim($pem), $key['pubkey']);
	}

	/**
	 * GoToSocial rejects unsigned requests for the actor, so its key document has to be sufficient.
	 */
	public function testKeyPathDoesNotNeedTheActor(): void
	{
		$pem = self::publicKey();
		$this->httpClient->expects(self::once())->method('get')->with(self::ACTOR . '/main-key')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, $pem)));

		self::assertSame(trim($pem), $this->fetchUnsignedKey(self::ACTOR . '/main-key', false)['pubkey']);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function dataOtherAddress(): array
	{
		return [
			'other path'             => ['https://remote.example/keys/1'],
			'other path below actor' => [self::ACTOR . '/keys/1'],
			'dot segments'           => [self::ACTOR . '/../../main-key'],
			'other scheme'           => ['http://remote.example/users/alice'],
		];
	}

	#[DataProvider('dataOtherAddress')]
	public function testDocumentWithOtherAddressIsNotUsedDirectly(string $url): void
	{
		$this->httpClient->expects(self::once())->method('get')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, self::publicKey())));

		self::assertSame([], $this->fetchUnsignedKey($url, false));
	}

	public function testRedirectedKeyPathIsNotUsedDirectly(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, self::publicKey()), redirectUrl: self::ACTOR . '/documents/1'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR . '/main-key', false));
	}

	public function testGoneReturnsTombstone(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(false, '', 'text/html', true));

		self::assertSame(
			['url' => self::ACTOR, 'pubkey' => '', 'type' => 'Tombstone'],
			$this->fetchUnsignedKey(self::ACTOR),
		);
	}

	public function testGoneFromAnotherHostReturnsNothing(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(false, gone: true, redirectUrl: 'https://other.example.com/'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR));
	}

	public function testFailedRequestReturnsNothing(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(false, code: '404'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR));
	}

	public function testInvalidContentTypeReturnsNothing(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, self::publicKey()), 'text/html'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR));
	}

	public function testInvalidJsonReturnsNothing(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(true, 'not json'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR));
	}

	/**
	 * A key id must not hand out the key of an actor on another host.
	 */
	public function testActorOnDifferentHostIsRejected(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(true, $this->actorDocument('https://victim.example/users/bob', self::publicKey())));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR . '#main-key'));
	}

	public function testDocumentRedirectedToAnotherHostIsRejected(): void
	{
		$this->httpClient->method('get')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, self::publicKey()), redirectUrl: 'https://other.example.com/'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR));
	}

	public function testActorWithoutKeyReturnsNothing(): void
	{
		$document = json_encode([
			'@context' => ['https://www.w3.org/ns/activitystreams'],
			'id'       => self::ACTOR,
			'type'     => 'Person',
		]);
		$this->httpClient->method('get')->willReturn($this->response(true, $document));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR));
	}

	/**
	 * A key document is only followed to its owner once, so a chain of key documents cannot loop.
	 */
	public function testKeyDocumentIsNotFollowedWhenOwnerLookupIsDisabled(): void
	{
		$document = json_encode([
			'@context'     => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
			'id'           => 'https://remote.example/keys/1',
			'type'         => 'CryptographicKey',
			'owner'        => self::ACTOR,
			'publicKeyPem' => self::publicKey(),
		]);
		$this->httpClient->expects(self::once())->method('get')->willReturn($this->response(true, $document));

		self::assertSame([], $this->fetchUnsignedKey('https://remote.example/keys/1', false));
	}

	/**
	 * Every signed request asks for the key, often several times per request.
	 * A failing remote system must not be asked again for each of them.
	 */
	public function testFailedKeyFetchIsNotRepeated(): void
	{
		$this->httpClient->expects(self::once())->method('get')->willReturn($this->response(false, code: '404'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR . '#main-key'));
		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR . '#main-key'));
	}

	/**
	 * A temporary failure must not reject every signed request of an actor without a stored key for minutes.
	 */
	#[DataProvider('temporaryFailureProvider')]
	public function testTemporaryKeyFetchFailureIsNotCached(string $code): void
	{
		$this->httpClient->expects(self::exactly(2))->method('get')->willReturn($this->response(false, code: $code));

		self::assertNull($this->fetchUnsignedKey(self::ACTOR . '#main-key'));
		self::assertNull($this->fetchUnsignedKey(self::ACTOR . '#main-key'));
	}

	/** @return array<string, array{string}> */
	public static function temporaryFailureProvider(): array
	{
		return [
			'rate limit'   => ['429'],
			'server error' => ['503'],
			'transport'    => ['500'],
		];
	}

	public function testFetchedKeyIsReused(): void
	{
		$pem = self::publicKey();
		$this->httpClient->expects(self::once())->method('get')->willReturn($this->response(true, $this->actorDocument(self::ACTOR, $pem)));

		$first = $this->fetchUnsignedKey(self::ACTOR . '#main-key');

		self::assertSame(trim($pem), $first['pubkey']);
		self::assertSame($first, $this->fetchUnsignedKey(self::ACTOR . '#main-key'));
	}

	/**
	 * Concurrent requests with the same key id must not each wait for the remote system.
	 */
	public function testConcurrentRequestDoesNotFetchTheKeyAgain(): void
	{
		$pem = self::publicKey();
		$this->httpClient->expects(self::once())->method('get')->willReturnCallback(function () use ($pem): ICanHandleHttpResponses {
			self::assertNull($this->fetchUnsignedKey(self::ACTOR . '#main-key'));
			return $this->response(true, $this->actorDocument(self::ACTOR, $pem));
		});

		self::assertSame(trim($pem), $this->fetchUnsignedKey(self::ACTOR . '#main-key')['pubkey']);
	}

	/**
	 * A concurrent request takes the key as soon as the other process has stored it.
	 */
	public function testConcurrentRequestTakesTheKeyOfTheOtherProcess(): void
	{
		$key = ['url' => self::ACTOR, 'pubkey' => self::publicKey(), 'type' => 'Person'];
		$this->httpClient->expects(self::once())->method('get')->willReturnCallback(function () use ($key): ICanHandleHttpResponses {
			$this->onClock = function () use ($key): void {
				foreach ($this->cache->getAllKeys() as $name) {
					$this->cache->set(preg_replace('/:pending$/', '', $name), $key);
				}
			};
			self::assertSame($key, $this->fetchUnsignedKey(self::ACTOR . '#main-key'));
			$this->onClock = null;
			return $this->response(false);
		});

		$this->fetchUnsignedKey(self::ACTOR . '#main-key');
	}

	/**
	 * The other process can store the key and remove its mark right after the waiting request looked for the key.
	 */
	public function testWaitingRequestTakesTheKeyStoredTogetherWithTheEndOfTheFetch(): void
	{
		$key         = ['url' => self::ACTOR, 'pubkey' => self::publicKey(), 'type' => 'Person'];
		$this->cache = new class ('localhost', $key) extends ArrayCache {
			private int $pendingLooks = 0;

			public function __construct(string $hostname, private readonly array $key)
			{
				parent::__construct($hostname);
			}

			public function get(string $key)
			{
				if (str_ends_with($key, ':pending')) {
					$this->pendingLooks++;
					if ($this->pendingLooks === 1) {
						// Another process fetches the key
						parent::set($key, true);
					} elseif ($this->pendingLooks === 2) {
						// The other process finishes between the look for the key and the look for the mark
						parent::set(substr($key, 0, -strlen(':pending')), $this->key);
						parent::delete($key);
					}
				}
				return parent::get($key);
			}
		};
		$this->httpClient->expects(self::never())->method('get');

		self::assertSame($key, $this->fetchUnsignedKey(self::ACTOR . '#main-key'));
	}

	/**
	 * A host that doesn't answer must not be asked for other key ids either.
	 */
	public function testHostIsSkippedAfterTimeout(): void
	{
		$this->httpClient->expects(self::once())->method('get')->willReturnCallback(function (): ICanHandleHttpResponses {
			$this->now = $this->now->modify('+60 seconds');
			return $this->response(false, error: 'cURL error 28: Operation timed out');
		});

		self::assertNull($this->fetchUnsignedKey(self::ACTOR . '#main-key'));
		self::assertNull($this->fetchUnsignedKey('https://remote.example/users/bob#main-key'));
	}

	/**
	 * The host is only skipped on the port that didn't answer.
	 */
	public function testOtherPortOfTheHostIsNotSkippedAfterTimeout(): void
	{
		$this->httpClient->expects(self::exactly(2))->method('get')->willReturnCallback(function (): ICanHandleHttpResponses {
			$this->now = $this->now->modify('+60 seconds');
			return $this->response(false, error: 'cURL error 28: Operation timed out');
		});

		self::assertNull($this->fetchUnsignedKey('https://remote.example:81/users/bob#main-key'));
		self::assertNull($this->fetchUnsignedKey(self::ACTOR . '#main-key'));
	}

	/**
	 * An error after a long wait occupies the worker as long as a timeout.
	 */
	public function testHostIsSkippedAfterSlowHttpError(): void
	{
		$this->httpClient->expects(self::once())->method('get')->willReturnCallback(function (): ICanHandleHttpResponses {
			$this->now = $this->now->modify('+60 seconds');
			return $this->response(false, code: '404');
		});

		self::assertNull($this->fetchUnsignedKey(self::ACTOR . '#main-key'));
		self::assertNull($this->fetchUnsignedKey('https://remote.example/users/bob#main-key'));
	}

	/**
	 * A fast failure, e.g. a response that is too large, doesn't occupy a worker.
	 */
	public function testHostIsNotSkippedAfterFastTransportFailure(): void
	{
		$this->httpClient->expects(self::exactly(2))->method('get')->willReturn($this->response(false, error: 'Response exceeds the size limit'));

		self::assertNull($this->fetchUnsignedKey(self::ACTOR . '#main-key'));
		self::assertNull($this->fetchUnsignedKey('https://remote.example/users/bob#main-key'));
	}

	/**
	 * An HTTP error is a fast answer, it says nothing about the other actors of the host.
	 */
	public function testHostIsNotSkippedAfterHttpError(): void
	{
		$this->httpClient->expects(self::exactly(2))->method('get')->willReturn($this->response(false, code: '404'));

		self::assertSame([], $this->fetchUnsignedKey(self::ACTOR . '#main-key'));
		self::assertSame([], $this->fetchUnsignedKey('https://remote.example/users/bob#main-key'));
	}

	public function testGetPublicKeyReturnsRsaKey(): void
	{
		$pem = self::publicKey();

		self::assertSame(trim($pem), APContact::getPublicKey(['w3id:publicKey' => ['w3id:publicKeyPem' => ['@value' => $pem]]]));
	}

	public function testGetPublicKeyFallsBackToEd25519Multikey(): void
	{
		$compacted = ['w3id:assertionMethod' => ['@type' => 'w3id:Multikey', 'w3id:publicKeyMultibase' => ['@value' => 'z6MkhaXgBZDvotDkL5257faiztiGiC2QtKLGpbnnEGta2doK']]];

		self::assertSame('z6MkhaXgBZDvotDkL5257faiztiGiC2QtKLGpbnnEGta2doK', APContact::getPublicKey($compacted));
	}

	public function testGetPublicKeyIgnoresUnknownMultibaseKey(): void
	{
		$compacted = ['w3id:assertionMethod' => ['w3id:publicKeyMultibase' => ['@value' => 'zQ3shNotEd25519']]];

		self::assertNull(APContact::getPublicKey($compacted));
	}

	public function testGetPublicKeyWithoutKeyIsNull(): void
	{
		self::assertNull(APContact::getPublicKey([]));
	}
}
