<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Util;

use Dice\Dice;
use Friendica\App\BaseURL;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Cache\Type\ArrayCache;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\DI;
use Friendica\Model\APContact;
use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Util\BasePath;
use Friendica\Util\HTTPSignature;
use gapple\StructuredFields\Parser;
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

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn('https://example.com');
		$baseUrl = new BaseURL($config, new NullLogger());

		$dice = $this->createMock(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			LoggerInterface::class      => new NullLogger(),
			ICanSendHttpRequests::class => $this->httpClient,
			ICanCache::class            => $this->cache,
			ClockInterface::class       => $clock,
			BasePath::class             => new BasePath(dirname(__DIR__, 3)),
			BaseURL::class              => $baseUrl,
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

	public static function dataParseSigned()
	{
		return [
			'signed1' => [
				'signature' => 'keyId="test-key-a", algorithm="hs2019",
       created=1402170695,
       headers="(request-target) (created) host date content-type digest
           content-length",
       signature="KXUj1H3ZOhv3Nk4xlRLTn4bOMlMOmFiud3VXrMa9MaLCxnVmrqOX5B
           ulRvB65YW/wQp0oT/nNQpXgOYeY8ovmHlpkRyz5buNDqoOpRsCpLGxsIJ9cX8
           XVsM9jy+Q1+RIlD9wfWoPHhqhoXt35ZkasuIDPF/AETuObs9QydlsqONwbK+T
           dQguDK/8Va1Pocl6wK1uLwqcXlxhPEb55EmdYB9pddDyHTADING7K4qMwof2m
           C3t8Pb0yoLZoZX5a4Or4FrCCKK/9BHAhq/RsVk0dTENMbTB4i7cHvKQu+o9xu
           YWuxyvBa0Z6NdOb0di70cdrSDEsL5Gz7LBY5J2N9KdGg=="',
				'assertion' => [
					'keyId'     => 'test-key-a',
					'algorithm' => 'hs2019',
					'created'   => '1402170695',
					'expires'   => null,
					'headers'   => ['(request-target)', '(created)', 'host', 'date', 'content-type', 'digest', 'content-length'],
					'signature' => base64_decode('KXUj1H3ZOhv3Nk4xlRLTn4bOMlMOmFiud3VXrMa9MaLCxnVmrqOX5BulRvB65YW/wQp0oT/nNQpXgOYeY8ovmHlpkRyz5buNDqoOpRsCpLGxsIJ9cX8XVsM9jy+Q1+RIlD9wfWoPHhqhoXt35ZkasuIDPF/AETuObs9QydlsqONwbK+TdQguDK/8Va1Pocl6wK1uLwqcXlxhPEb55EmdYB9pddDyHTADING7K4qMwof2mC3t8Pb0yoLZoZX5a4Or4FrCCKK/9BHAhq/RsVk0dTENMbTB4i7cHvKQu+o9xuYWuxyvBa0Z6NdOb0di70cdrSDEsL5Gz7LBY5J2N9KdGg=='),
				],
			],
			'signed2' => [
				'signature' => 'Signature keyId="acct:admin@friendica.local",algorithm="rsa-sha512",created=1402170695,headers="accept x-open-web-auth",signature="lZzgtUOtyko/ZUjTRq6kUye6VmLbF2Zrku9TMl+9LEEdt7rxXOd+jpRr8L0s0G0oYSrbMzArgnk5S2XAz1XLi6GhoEgpyKJNmpnYUc/GvD86k0Cmb12TQF7B4Zv8k6h5LLCHppMi5myNIqQ95mqzVeWewCTgUupZVaqJxUAve1Uyx12jlzfYo6HAprXHhZKbLSAVfg+qiS8ufVp4coCYguioSMtMd4QvCFtAO3rFGwZ5yizXmPiKjhLQqxoy15+1VifTeAy8KJ+nPy+XeakpiYTfbPuCvaDqAMqboFx+J5epKS7M2T581oIgpSmQpHpkfCU8AT/JJ99Kktyzfn+ctK3Q8bKSjZQOT9S66S1b04jvFMggDM7p8Zu+Nr/SaS7ro5Yr7Fc200CM7yoRvef7MKQ7o0HASP8sMQwtSB4k+NlNBLUu9Eo/6P16bzx27cg3yGyuh15qmU8dL9heHqBL+E/m96BTZKIB5D81TkO/m0MpvJIxR0NfS9qKFcCAoev8kfcGcnVxtcxuCys7M/iW4ykJoMhFJDnsfN7mygOledeTmug8ARm0WpxUhtoNqhQrDXjAGbuPnQ1B/fPNwKVrHdFa2i/va0kgwa5+yh2ACqyMfrKCSkv2Prni3iKTKs8W0o/bF6FFeSqPsCGxneSMoYx3FOaSy6ts2gyuAwEozSg="',
				'assertion' => [
					'keyId'     => 'acct:admin@friendica.local',
					'algorithm' => 'rsa-sha512',
					'created'   => '1402170695',
					'expires'   => null,
					'headers'   => ['accept', 'x-open-web-auth'],
					'signature' => base64_decode('lZzgtUOtyko/ZUjTRq6kUye6VmLbF2Zrku9TMl+9LEEdt7rxXOd+jpRr8L0s0G0oYSrbMzArgnk5S2XAz1XLi6GhoEgpyKJNmpnYUc/GvD86k0Cmb12TQF7B4Zv8k6h5LLCHppMi5myNIqQ95mqzVeWewCTgUupZVaqJxUAve1Uyx12jlzfYo6HAprXHhZKbLSAVfg+qiS8ufVp4coCYguioSMtMd4QvCFtAO3rFGwZ5yizXmPiKjhLQqxoy15+1VifTeAy8KJ+nPy+XeakpiYTfbPuCvaDqAMqboFx+J5epKS7M2T581oIgpSmQpHpkfCU8AT/JJ99Kktyzfn+ctK3Q8bKSjZQOT9S66S1b04jvFMggDM7p8Zu+Nr/SaS7ro5Yr7Fc200CM7yoRvef7MKQ7o0HASP8sMQwtSB4k+NlNBLUu9Eo/6P16bzx27cg3yGyuh15qmU8dL9heHqBL+E/m96BTZKIB5D81TkO/m0MpvJIxR0NfS9qKFcCAoev8kfcGcnVxtcxuCys7M/iW4ykJoMhFJDnsfN7mygOledeTmug8ARm0WpxUhtoNqhQrDXjAGbuPnQ1B/fPNwKVrHdFa2i/va0kgwa5+yh2ACqyMfrKCSkv2Prni3iKTKs8W0o/bF6FFeSqPsCGxneSMoYx3FOaSy6ts2gyuAwEozSg='),
				],
			],
		];
	}

	public static function dataHeader()
	{
		return [
			'signed' => [
				'privKey' => '-----BEGIN PRIVATE KEY-----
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
G1vVmRgkLDqhc4+r3wDz3qy6JpV7tg==
-----END PRIVATE KEY-----',
				'keyId'  => 'acct:admin@friendica.local',
				'header' => [
					'Accept'          => 'application/x-dfrn+json, application/x-zot+json',
					'X-Open-Web-Auth' => '1dde649b855fd1aae542a91c4edd8c3a7a4c59d8eaf3136cdee05dfc16a30bac',
				],
				'signature' => 'Signature keyId="acct:admin@friendica.local",algorithm="rsa-sha512",headers="accept x-open-web-auth",signature="cb09/wdmRdFhrQUczL0lR6LTkVh8qb/vYh70DFCW40QrzvuUYHzJ+GqqJW6tcCb2rXP4t+aobWKfZ4wFMBtVbejAiCgF01pzEBJfDevdyu7khlfKo+Gtw1CGk4/0so1QmqASeHdlG3ID3GnmuovqZn2v5f5D+1UAJ6Pu6mtAXrGRntoEM/oqYBAsRrMtDSDAE4tnOSDu2YfVJJLfyUX1ZWjUK0ejZXZ0YTDJwU8PqRcRX17NhBaDq82dEHlfhD7I/aOclwVbfKIi5Ud619XCxPq0sAAYso17MhUm40oBCJVze2x4pswJhv9IFYohtR5G/fKkz2eosu3xeRflvGicS4JdclhTRgCGWDy10DV76FiXiS5N2clLXreHItWEXlZKZx6m9zAZoEX92VRnc4BY4jDsRR89Pl88hELaxiNipviyHS7XYZTRnkLM+nvtOcxkHSCbEs7oGw+AX+pLHoU5otNOqy+ZbXQ1cUvFOBYZmYdX3DiWaLfBKraakPkslJuU3yJu95X1qYmQTpOZDR4Ma/yf5fmWJh5D9ywnXxxd6RaupoO6HTtIl6gmsfcsyZNi5hRbbgPI3BiQwGYVGF6qzJpEOMzEyHyAuFeanhicc8b+P+DCwXni5sjM7ntKwShbCBP80KHSdoumORin3/PYgHCmHZVv71N0HNlPZnyVzZw="',
			],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataParseSigned')]
	public function testParseSigheader(string $signature, array $assertion): void
	{
		$headers = HTTPSignature::parseSigheader($signature);
		self::assertEquals($assertion, $headers);
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataHeader')]
	public function testSignHeader(string $privKey, string $keyId, array $header, string $signature): void
	{
		$signed = HTTPSignature::createSig($header, $privKey, $keyId);
		self::assertEquals($signature, $signed['Authorization'][0]);
	}

	/**
	 * The signature base for the "full coverage" example from RFC 9421, appendix B.2.3
	 */
	public function testRfc9421SignatureBase(): void
	{
		$context = [
			'method'    => 'POST',
			'scheme'    => 'https',
			'authority' => 'example.com',
			'target'    => '/foo?param=Value&Pet=dog',
		];

		$headers = [
			'date'           => 'Tue, 20 Apr 2021 02:07:55 GMT',
			'content-type'   => 'application/json',
			'content-length' => '18',
			'content-digest' => 'sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:',
		];

		$components = ['date', '@method', '@path', '@query', '@authority', 'content-type', 'content-digest', 'content-length'];
		$params     = '("date" "@method" "@path" "@query" "@authority" "content-type" "content-digest" "content-length");created=1618884473;keyid="test-key-rsa-pss"';

		$expected = '"date": Tue, 20 Apr 2021 02:07:55 GMT' . "\n"
			. '"@method": POST' . "\n"
			. '"@path": /foo' . "\n"
			. '"@query": ?param=Value&Pet=dog' . "\n"
			. '"@authority": example.com' . "\n"
			. '"content-type": application/json' . "\n"
			. '"content-digest": sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:' . "\n"
			. '"content-length": 18' . "\n"
			. '"@signature-params": ' . $params;

		self::assertEquals($expected, HTTPSignature::rfc9421SignatureBase($components, $params, $context, $headers));
	}

	public function testRfc9421SignatureBaseDerivedComponents(): void
	{
		$context = [
			'method'    => 'GET',
			'scheme'    => 'https',
			'authority' => 'example.com',
			'target'    => '/users/foo/outbox?page=2',
		];

		$components = ['@method', '@target-uri', '@authority', '@path', '@query'];
		$params     = '("@method" "@target-uri" "@authority" "@path" "@query");created=1618884473;keyid="test-key"';

		$expected = '"@method": GET' . "\n"
			. '"@target-uri": https://example.com/users/foo/outbox?page=2' . "\n"
			. '"@authority": example.com' . "\n"
			. '"@path": /users/foo/outbox' . "\n"
			. '"@query": ?page=2' . "\n"
			. '"@signature-params": ' . $params;

		self::assertEquals($expected, HTTPSignature::rfc9421SignatureBase($components, $params, $context, []));
	}

	public function testRfc9421SignatureBaseRejectsUnknownComponent(): void
	{
		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/foo'];

		self::assertNull(HTTPSignature::rfc9421SignatureBase(['@status'], '("@status")', $context, []));
		self::assertNull(HTTPSignature::rfc9421SignatureBase(['signature'], '("signature")', $context, []));
	}

	/**
	 * Parses the covered components of a "Signature-Input" inner list
	 */
	private function components(string $list): array
	{
		return Parser::parseList('(' . $list . ')')[0]->getValue();
	}

	/**
	 * Structured field parameters from RFC 9421, section 2.1.1 to 2.1.3
	 */
	public function testRfc9421SignatureBaseStructuredFields(): void
	{
		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/'];
		$headers = [
			'example-dict'   => 'a=1,    b=2;x=1;y=2,   c=(a   b    c)',
			'example-header' => ['value, with, lots', 'of, commas'],
		];

		$expected = '"example-dict";sf: a=1, b=2;x=1;y=2, c=(a b c)' . "\n"
			. '"example-dict";key="b": 2;x=1;y=2' . "\n"
			. '"example-dict";key="c": (a b c)' . "\n"
			. '"example-header";bs: :dmFsdWUsIHdpdGgsIGxvdHM=:, :b2YsIGNvbW1hcw==:' . "\n"
			. '"@signature-params": ("x")';

		$components = $this->components('"example-dict";sf "example-dict";key="b" "example-dict";key="c" "example-header";bs');

		self::assertSame($expected, HTTPSignature::rfc9421SignatureBase($components, '("x")', $context, $headers));
	}

	/**
	 * A plain field and the "sf" form differ in the way the value is normalized
	 */
	public function testRfc9421SignatureBaseStructuredFieldTypes(): void
	{
		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/'];
		$headers = ['example-list' => '  1,  "a";q=0.5 ', 'example-item' => '  ?1;a=b'];

		$expected = '"example-list";sf: 1, "a";q=0.5' . "\n"
			. '"example-item";sf: ?1;a=b' . "\n"
			. '"@signature-params": ("x")';

		self::assertSame($expected, HTTPSignature::rfc9421SignatureBase($this->components('"example-list";sf "example-item";sf'), '("x")', $context, $headers));
		self::assertSame(
			'"example-list": 1,  "a";q=0.5' . "\n" . '"@signature-params": ("x")',
			HTTPSignature::rfc9421SignatureBase($this->components('"example-list"'), '("x")', $context, $headers),
		);
	}

	public function testRfc9421SignatureBaseInvalidParameters(): void
	{
		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/'];
		$headers = ['example-dict' => 'a=1, b=2', 'example-text' => 'not valid!'];

		// A key that is not part of the dictionary
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-dict";key="c"'), '("x")', $context, $headers));
		// "bs" cannot be combined with "sf" or "key"
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-dict";bs;sf'), '("x")', $context, $headers));
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-dict";bs;key="a"'), '("x")', $context, $headers));
		// Trailers and unknown parameters are not supported
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-text";tr'), '("x")', $context, $headers));
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-text";foo'), '("x")', $context, $headers));
		// A value that is not a structured field
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-text";sf'), '("x")', $context, $headers));
		// "name" is only valid for "@query-param"
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"@method";name="a"'), '("x")', $context, $headers));
	}

	/**
	 * Each component identifier must occur only once (RFC 9421, section 2.5).
	 * The same header with different parameters is still allowed, see the structured fields test.
	 */
	public function testRfc9421SignatureBaseRejectsRepeatedIdentifiers(): void
	{
		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/'];
		$headers = ['example-dict' => 'a=1, b=2'];

		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-dict" "example-dict"'), '("x")', $context, $headers));
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-dict";key="a" "example-dict";key="a"'), '("x")', $context, $headers));
	}

	public function testRfc9421SignatureBaseRejectsNonStringKeyParameter(): void
	{
		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/'];
		$headers = ['example-dict' => 'a=1, b=2'];

		// A "key" parameter that the parser returns as a Date cannot be cast to a string
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"example-dict";key=@1'), '("x")', $context, $headers));
	}

	public function testRfc9421SignatureBaseSfKeepsRepeatedListMembers(): void
	{
		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/'];
		$headers = ['example-list' => 'gzip;q=1, gzip;q=2'];

		// A list keeps repeated members, while a dictionary would drop them
		$base = HTTPSignature::rfc9421SignatureBase($this->components('"example-list";sf'), '("x")', $context, $headers);

		self::assertStringContainsString('gzip;q=1', (string) $base);
		self::assertStringContainsString('gzip;q=2', (string) $base);
	}

	public function testRfc9421VerificationRejectsExcessiveComponents(): void
	{
		$components   = implode(' ', array_map(fn (int $i): string => '"x' . $i . '"', range(1, 60)));
		$http_headers = [
			'HTTP_SIGNATURE_INPUT' => 'sig1=(' . $components . ');keyid="test"',
			'HTTP_SIGNATURE'       => 'sig1=:AAAA:',
			'REQUEST_METHOD'       => 'GET',
			'REQUEST_URI'          => '/',
		];

		// More than 50 covered components are rejected before the signature base is built,
		// so no key is fetched for such a request
		$result = (new \ReflectionMethod(HTTPSignature::class, 'getSignerRfc9421'))->invoke(null, '', $http_headers);

		self::assertFalse($result);
	}

	/**
	 * Query parameters from RFC 9421, section 2.2.8
	 */
	public function testRfc9421SignatureBaseQueryParam(): void
	{
		$context = [
			'method'    => 'GET',
			'scheme'    => 'https',
			'authority' => 'example.com',
			'target'    => '/parameters?var=this%20is%20a%20big%0Amultiline%20value&bar=with+plus+whitespace&fa%C3%A7ade%22%3A%20=something&empty=&dup=1&dup=2',
		];

		$expected = '"@query-param";name="var": this%20is%20a%20big%0Amultiline%20value' . "\n"
			. '"@query-param";name="bar": with%20plus%20whitespace' . "\n"
			. '"@query-param";name="fa%C3%A7ade%22%3A%20": something' . "\n"
			. '"@query-param";name="empty": ' . "\n"
			. '"@signature-params": ("x")';

		$components = $this->components('"@query-param";name="var" "@query-param";name="bar" "@query-param";name="fa%C3%A7ade%22%3A%20" "@query-param";name="empty"');
		self::assertSame($expected, HTTPSignature::rfc9421SignatureBase($components, '("x")', $context, []));

		// "*" is kept and "~" is encoded, in the name as well as in the value
		self::assertSame(
			'"@query-param";name="k%7E*": x%7Ey*z' . "\n" . '"@signature-params": ("x")',
			HTTPSignature::rfc9421SignatureBase($this->components('"@query-param";name="k%7E*"'), '("x")', ['target' => '/?k~*=x~y*z'] + $context, []),
		);

		// Missing and repeated parameters, and a missing name
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"@query-param";name="missing"'), '("x")', $context, []));
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"@query-param";name="dup"'), '("x")', $context, []));
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"@query-param"'), '("x")', $context, []));
	}

	/**
	 * Components of a response with the "req" parameter, RFC 9421, section 2.4
	 */
	public function testRfc9421SignatureBaseResponse(): void
	{
		$request = [
			'context' => ['method' => 'POST', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/foo?param=Value'],
			'headers' => ['content-digest' => 'sha-256=:abc=:'],
		];
		$response = ['status' => 503];

		$expected = '"@status": 503' . "\n"
			. '"@method";req: POST' . "\n"
			. '"@authority";req: example.com' . "\n"
			. '"content-digest";req: sha-256=:abc=:' . "\n"
			. '"content-digest";req;key="sha-256": :abc=:' . "\n"
			. '"@signature-params": ("x")';

		$components = $this->components('"@status" "@method";req "@authority";req "content-digest";req "content-digest";req;key="sha-256"');
		self::assertSame($expected, HTTPSignature::rfc9421SignatureBase($components, '("x")', $response, ['content-digest' => 'other'], $request));

		// Without the request there is nothing to refer to, and a request has no status
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"@method";req'), '("x")', $request['context'], []));
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"@status"'), '("x")', $request['context'], []));
		self::assertNull(HTTPSignature::rfc9421SignatureBase($this->components('"@status";req'), '("x")', $response, [], $request));
	}

	/**
	 * Verifies the rsa-pss-sha512 signature from RFC 9421, appendix B.2.3 against its test key
	 */
	public function testRfc9421VerifyRsaPss(): void
	{
		$pubKey = "-----BEGIN PUBLIC KEY-----\n"
			. "MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAr4tmm3r20Wd/PbqvP1s2\n"
			. "+QEtvpuRaV8Yq40gjUR8y2Rjxa6dpG2GXHbPfvMs8ct+Lh1GH45x28Rw3Ry53mm+\n"
			. "oAXjyQ86OnDkZ5N8lYbggD4O3w6M6pAvLkhk95AndTrifbIFPNU8PPMO7OyrFAHq\n"
			. "gDsznjPFmTOtCEcN2Z1FpWgchwuYLPL+Wokqltd11nqqzi+bJ9cvSKADYdUAAN5W\n"
			. "Utzdpiy6LbTgSxP7ociU4Tn0g5I6aDZJ7A8Lzo0KSyZYoA485mqcO0GVAdVw9lq4\n"
			. "aOT9v6d+nb4bnNkQVklLQ3fVAvJm+xdDOp9LCNCN48V2pnDOkFV6+U9nV5oyc6XI\n"
			. "2wIDAQAB\n"
			. "-----END PUBLIC KEY-----\n";

		$signature = base64_decode(
			'bbN8oArOxYoyylQQUU6QYwrTuaxLwjAC9fbY2F6SVWvh0yBiMIRGOnMYwZ/5MR6fb0Kh1rIRASVxFkeGt683+qRpRRU5p2v'
			. 'oTp768ZrCUb38K0fUxN0O0iC59DzYx8DFll5GmydPxSmme9v6ULbMFkl+V5B1TP/yPViV7KsLNmvKiLJH1pFkh/aYA2HXXZ'
			. 'zNBXmIkoQoLd7YfW91kE9o/CCoC1xMy7JA1ipwvKvfrs65ldmlu9bpG6A9BmzhuzF8Eim5f8ui9eH8LZH896+QIF61ka39V'
			. 'Brohr9iyMUJpvRX2Zbhl5ZJzSRxpJyoEZAFL2FUo5fTIztsDZKEgM4cUA==',
		);

		$context = ['method' => 'POST', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/foo?param=Value&Pet=dog'];
		$headers = [
			'date'           => 'Tue, 20 Apr 2021 02:07:55 GMT',
			'content-type'   => 'application/json',
			'content-length' => '18',
			'content-digest' => 'sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:',
		];
		$components = ['date', '@method', '@path', '@query', '@authority', 'content-type', 'content-digest', 'content-length'];
		$params     = '("date" "@method" "@path" "@query" "@authority" "content-type" "content-digest" "content-length");created=1618884473;keyid="test-key-rsa-pss"';

		$base = HTTPSignature::rfc9421SignatureBase($components, $params, $context, $headers);

		$verify = new \ReflectionMethod(HTTPSignature::class, 'verifySignature');

		self::assertTrue($verify->invoke(null, $base, $signature, $pubKey, 'rsa-pss-sha512'));
		self::assertFalse($verify->invoke(null, $base . ' ', $signature, $pubKey, 'rsa-pss-sha512'));
	}

	/**
	 * Verifies the rsa-v1_5-sha256 "proxy_sig" from RFC 9421, section 3.2 against its test key
	 */
	public function testRfc9421VerifyRsaV15(): void
	{
		$pubKey = "-----BEGIN PUBLIC KEY-----\n"
			. "MIIBIjANBgkqhkiG9w0BAQEFAAOCAQ8AMIIBCgKCAQEAhAKYdtoeoy8zcAcR874L\n"
			. "8cnZxKzAGwd7v36APp7Pv6Q2jdsPBRrwWEBnez6d0UDKDwGbc6nxfEXAy5mbhgaj\n"
			. "zrw3MOEt8uA5txSKobBpKDeBLOsdJKFqMGmXCQvEG7YemcxDTRPxAleIAgYYRjTS\n"
			. "d/QBwVW9OwNFhekro3RtlinV0a75jfZgkne/YiktSvLG34lw2zqXBDTC5NHROUqG\n"
			. "TlML4PlNZS5Ri2U4aCNx2rUPRcKIlE0PuKxI4T+HIaFpv8+rdV6eUgOrB2xeI1dS\n"
			. "FFn/nnv5OoZJEIB+VmuKn3DCUcCZSFlQPSXSfBDiUGhwOw76WuSSsf1D4b/vLoJ1\n"
			. "0wIDAQAB\n"
			. "-----END PUBLIC KEY-----\n";

		$signature = base64_decode(
			'S6ZzPXSdAMOPjN/6KXfXWNO/f7V6cHm7BXYUh3YD/fRad4BCaRZxP+JH+8XY1I6+8Cy+CM5g92iHgxtRPz+MjniOaYmdkDc'
			. 'nL9cCpXJleXsOckpURl49GwiyUpZ10KHgOEe11sx3G2gxI8S0jnxQB+Pu68U9vVcasqOWAEObtNKKZd8tSFu7LB5YAv0RAG'
			. 'hB8tmpv7sFnIm9y+7X5kXQfi8NMaZaA8i2ZHwpBdg7a6CMfwnnrtflzvZdXAsD3LH2TwevU+/PBPv0B6NMNk93wUs/vfJvy'
			. 'e+YuI87HU38lZHowtznbLVdp770I6VHR6WfgS9ddzirrswsE1w5o0LV/g==',
		);

		$context = ['method' => 'POST', 'scheme' => 'https', 'authority' => 'origin.host.internal.example', 'target' => '/foo?param=Value&Pet=dog'];
		$headers = [
			'content-digest' => 'sha-512=:WZDPaVn/7XgHaAy8pmojAkGWoRx2UFChF41A2svX+TaPm+AbwAgBWnrIiYllu7BNNyealdVLvRwEmTHWXvJwew==:',
			'content-type'   => 'application/json',
			'content-length' => '18',
			'forwarded'      => 'for=192.0.2.123;host=example.com;proto=https',
		];
		$components = ['@method', '@authority', '@path', 'content-digest', 'content-type', 'content-length', 'forwarded'];
		$params     = '("@method" "@authority" "@path" "content-digest" "content-type" "content-length" "forwarded");created=1618884480;keyid="test-key-rsa";alg="rsa-v1_5-sha256";expires=1618884540';

		$base = HTTPSignature::rfc9421SignatureBase($components, $params, $context, $headers);

		$verify = new \ReflectionMethod(HTTPSignature::class, 'verifySignature');

		self::assertTrue($verify->invoke(null, $base, $signature, $pubKey, 'sha256'));
	}

	/**
	 * An outgoing RFC 9421 POST signature verifies against the signing key
	 */
	public function testSignRequestRfc9421Post(): void
	{
		$keypair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		openssl_pkey_export($keypair, $privKey);
		$pubKey = openssl_pkey_get_details($keypair)['key'];

		$body    = '{"type":"Create"}';
		$url     = 'https://remote.example/inbox';
		$headers = HTTPSignature::signRequestRfc9421('POST', $url, $body, $privKey, 'https://local.example/actor#main-key');

		self::assertArrayHasKey('Content-Digest', $headers);
		self::assertSame('sha-256=:' . base64_encode(hash('sha256', $body, true)) . ':', $headers['Content-Digest']);
		self::assertStringStartsWith('sig1=("@method" "@target-uri" "content-digest");created=', $headers['Signature-Input']);

		$params = substr((string) $headers['Signature-Input'], strlen('sig1='));
		$base   = HTTPSignature::rfc9421SignatureBase(
			['@method', '@target-uri', 'content-digest'],
			$params,
			['method' => 'POST', 'scheme' => 'https', 'authority' => 'remote.example', 'target' => '/inbox'],
			['content-digest' => $headers['Content-Digest']],
		);

		$signature = base64_decode(substr((string) $headers['Signature'], strlen('sig1=:'), -1));

		$verify = new \ReflectionMethod(HTTPSignature::class, 'verifySignature');
		self::assertTrue($verify->invoke(null, $base, $signature, $pubKey, 'sha256'));
	}

	/**
	 * An outgoing RFC 9421 GET signature covers method and target only, no digest
	 */
	public function testSignRequestRfc9421Get(): void
	{
		$keypair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		openssl_pkey_export($keypair, $privKey);
		$pubKey = openssl_pkey_get_details($keypair)['key'];

		$url     = 'https://remote.example/users/bob/outbox?page=2';
		$headers = HTTPSignature::signRequestRfc9421('GET', $url, null, $privKey, 'https://local.example/actor#main-key');

		self::assertArrayNotHasKey('Content-Digest', $headers);
		self::assertStringStartsWith('sig1=("@method" "@target-uri");created=', $headers['Signature-Input']);

		$params = substr((string) $headers['Signature-Input'], strlen('sig1='));
		$base   = HTTPSignature::rfc9421SignatureBase(
			['@method', '@target-uri'],
			$params,
			['method' => 'GET', 'scheme' => 'https', 'authority' => 'remote.example', 'target' => '/users/bob/outbox?page=2'],
			[],
		);

		$signature = base64_decode(substr((string) $headers['Signature'], strlen('sig1=:'), -1));

		$verify = new \ReflectionMethod(HTTPSignature::class, 'verifySignature');
		self::assertTrue($verify->invoke(null, $base, $signature, $pubKey, 'sha256'));
	}

	/**
	 * Verifies the ed25519 signature from RFC 9421, appendix B.2.6 against its Multikey
	 */
	public function testRfc9421VerifyEd25519(): void
	{
		// RFC 9421 appendix B.1.4 test-key-ed25519 as a multibase Multikey value
		$multikey  = 'z6Mkh4LmfP1ev9MNPGr7JbEbtD6BD4fsu1duEj83PMCs3xHG';
		$signature = base64_decode('wqcAqbmYJ2ji2glfAMaRy4gruYYnx2nEFN2HN6jrnDnQCK1u02Gb04v9EDgwUPiu4A0w6vuQv5lIp5WPpBKRCw==');

		$context = ['method' => 'POST', 'scheme' => 'https', 'authority' => 'example.com', 'target' => '/foo?param=Value&Pet=dog'];
		$headers = [
			'date'           => 'Tue, 20 Apr 2021 02:07:55 GMT',
			'content-type'   => 'application/json',
			'content-length' => '18',
		];
		$components = ['date', '@method', '@path', '@authority', 'content-type', 'content-length'];
		$params     = '("date" "@method" "@path" "@authority" "content-type" "content-length");created=1618884473;keyid="test-key-ed25519"';

		$base = HTTPSignature::rfc9421SignatureBase($components, $params, $context, $headers);

		$verify = new \ReflectionMethod(HTTPSignature::class, 'verifySignature');
		self::assertTrue($verify->invoke(null, $base, $signature, $multikey, 'ed25519'));
		self::assertFalse($verify->invoke(null, $base . ' ', $signature, $multikey, 'ed25519'));
		self::assertFalse($verify->invoke(null, $base, $signature, 'not-a-key', 'ed25519'));
	}

	/**
	 * Issue 14973: the query string is part of the draft-cavage "(request-target)"
	 */
	public function testRequestTargetIncludesQueryString(): void
	{
		$requestTarget = new \ReflectionMethod(HTTPSignature::class, 'requestTarget');

		self::assertSame('get /users/foo/outbox?page=2', $requestTarget->invoke(null, 'GET', 'https://social.example/users/foo/outbox?page=2'));
		self::assertSame('post /inbox', $requestTarget->invoke(null, 'POST', 'https://social.example/inbox'));

		// The legacy path-only form used for the backward-compatible retry
		self::assertSame('get /users/foo/outbox', $requestTarget->invoke(null, 'GET', 'https://social.example/users/foo/outbox?page=2', false));
	}

	/**
	 * Issue 14973: an outgoing signed GET signs the query string, and the retry drops it
	 */
	public function testCavageSignedGetCoversQueryString(): void
	{
		$keypair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		openssl_pkey_export($keypair, $privKey);
		$pubKey = openssl_pkey_get_details($keypair)['key'];

		$signGet         = new \ReflectionMethod(HTTPSignature::class, 'signGet');
		$buildSignedData = new \ReflectionMethod(HTTPSignature::class, 'buildSignedData');
		$owner           = ['uprvkey' => $privKey, 'url' => 'https://local.example/actor'];
		$url             = 'https://remote.example/users/bob/outbox?min_id=1';

		foreach (['/users/bob/outbox?min_id=1' => true, '/users/bob/outbox' => false] as $target => $withQuery) {
			$header = $signGet->invoke(null, [], $url, $owner, $withQuery);

			$signedData = $buildSignedData->invoke(null, ['(request-target)', 'date', 'host'], [
				'(request-target)' => 'get ' . $target,
				'date'             => $header['Date'],
				'host'             => $header['Host'],
			]);

			preg_match('/signature="([^"]+)"/', (string) $header['Signature'], $match);
			self::assertSame(1, openssl_verify($signedData, base64_decode($match[1]), $pubKey, OPENSSL_ALGO_SHA256));
		}
	}

	/**
	 * An RSA signature with no "alg" parameter is verified against both PKCS#1 v1.5
	 * and PSS (the FASP discovery service signs with rsa-pss-sha512 and no "alg").
	 */
	public function testRfc9421RsaWithoutAlgParameter(): void
	{
		$keypair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		openssl_pkey_export($keypair, $privKey);
		$pubKey = openssl_pkey_get_details($keypair)['key'];

		$context = ['method' => 'GET', 'scheme' => 'https', 'authority' => 'friendica.example', 'target' => '/followers/alice'];
		$digest  = 'sha-256=:47DEQpj8HBSa+/TImW+5JCeuQeRkm5NMpJWZG3hSuFU=:';
		$params  = '("@method" "@target-uri" "content-digest");created=1618884473;keyid="https://fasp.example/actor#main-key"';
		$base    = HTTPSignature::rfc9421SignatureBase(['@method', '@target-uri', 'content-digest'], $params, $context, ['content-digest' => $digest]);

		$key = \phpseclib3\Crypt\PublicKeyLoader::load($privKey);
		self::assertInstanceOf(\phpseclib3\Crypt\RSA::class, $key);
		$signer = $key->withPadding(\phpseclib3\Crypt\RSA::SIGNATURE_PSS)->withHash('sha512')->withMGFHash('sha512');
		self::assertInstanceOf(\phpseclib3\Crypt\Common\PrivateKey::class, $signer);
		$signature = $signer->sign($base);

		$algorithms    = new \ReflectionMethod(HTTPSignature::class, 'rfc9421Algorithms');
		$keyAlgorithms = new \ReflectionMethod(HTTPSignature::class, 'keyAlgorithms');
		$verify        = new \ReflectionMethod(HTTPSignature::class, 'verifySignature');

		$candidates = $keyAlgorithms->invoke(null, $pubKey, $algorithms->invoke(null, ''));
		self::assertSame(['sha256', 'rsa-pss-sha512'], $candidates);

		$verified = false;
		foreach ($candidates as $candidate) {
			$verified = $verified || $verify->invoke(null, $base, $signature, $pubKey, $candidate);
		}
		self::assertTrue($verified);

		// A multibase key never gets an RSA verification attempt
		self::assertSame(['ed25519'], $keyAlgorithms->invoke(null, 'z6MkExample', $algorithms->invoke(null, '')));
	}

	/**
	 * A signature without "created" has no lower time bound and is rejected, even
	 * when the body and its Content-Digest match.
	 */
	public function testRfc9421RequiresCreated(): void
	{
		$check = new \ReflectionMethod(HTTPSignature::class, 'rfc9421CheckContent');

		$components = ['@method', '@target-uri', 'content-digest'];
		$digest     = 'sha-256=:RBNvo1WzZ4oRRq0W9+hknpT7T8If536DEMBg9hyq/4o=:';

		self::assertFalse($check->invoke(null, '{}', $components, $digest, 0, 0));
		self::assertTrue($check->invoke(null, '{}', $components, $digest, time(), 0));
	}

	/**
	 * Only a digest that is covered by the signature may be used to verify the body
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataRfc9421SignedDigest')]
	public function testRfc9421SignedDigest(string $components, string $header, bool $expected): void
	{
		$signedDigest = new \ReflectionMethod(HTTPSignature::class, 'rfc9421SignedDigest');
		$check        = new \ReflectionMethod(HTTPSignature::class, 'rfc9421CheckContent');

		$input  = Parser::parseList('(' . $components . ')')[0];
		$digest = $signedDigest->invoke(null, $input, ['content-digest' => $header]);

		self::assertSame($expected, $check->invoke(null, '{}', ['@method', 'content-digest'], $digest, time(), 0));
	}

	public static function dataRfc9421SignedDigest(): array
	{
		$valid = 'sha-256=:RBNvo1WzZ4oRRq0W9+hknpT7T8If536DEMBg9hyq/4o=:';

		return [
			'whole header'         => ['"@method" "content-digest"', $valid, true],
			'sf'                   => ['"@method" "content-digest";sf', $valid, true],
			'signed key'           => ['"@method" "content-digest";key="sha-256"', 'foo=:YWJj:, ' . $valid, true],
			'several keys'         => ['"content-digest";key="foo" "content-digest";key="sha-256"', 'foo=:YWJj:, ' . $valid, true],
			'other key signed'     => ['"@method" "content-digest";key="foo"', 'foo=:YWJj:, ' . $valid, false],
			'signed key not bytes' => ['"@method" "content-digest";key="sha-512"', 'sha-512=1, ' . $valid, false],
			'signed key mismatch'  => ['"@method" "content-digest";key="sha-256"', 'sha-256=:YWJj:', false],
			'missing header'       => ['"@method" "content-digest"', '', false],
		];
	}

	/**
	 * A signature whose components carry parameters verifies after the "Signature-Input" header was parsed
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider('dataRfc9421ParsedInput')]
	public function testRfc9421ParsedInput(string $components, array $headers, string $target): void
	{
		$keypair = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		openssl_pkey_export($keypair, $privKey);
		$pubKey = openssl_pkey_get_details($keypair)['key'];

		$context = ['method' => 'POST', 'scheme' => 'https', 'authority' => 'example.com', 'target' => $target];
		$input   = '(' . $components . ');created=' . time() . ';keyid="test-key";alg="rsa-v1_5-sha256"';

		// What the sender signs: the components are built from the plain identifiers
		$items = Parser::parseList('(' . $components . ')')[0]->getValue();
		$base  = HTTPSignature::rfc9421SignatureBase($items, $input, $context, $headers);
		self::assertNotNull($base);
		self::assertTrue(openssl_sign($base, $signature, $privKey, OPENSSL_ALGO_SHA256));

		// What the receiver does: it parses the "Signature-Input" header
		$received = iterator_to_array(Parser::parseDictionary('sig1=' . $input))['sig1'];
		$check    = HTTPSignature::rfc9421InputBase($received, $context, $headers);
		self::assertSame($base, $check);

		$verify = new \ReflectionMethod(HTTPSignature::class, 'verifySignature');
		self::assertTrue($verify->invoke(null, $check, $signature, $pubKey, 'sha256'));

		// A changed message must not verify
		$changed = HTTPSignature::rfc9421InputBase($received, ['method' => 'GET'] + $context, $headers);
		self::assertFalse($verify->invoke(null, (string) $changed, $signature, $pubKey, 'sha256'));
	}

	public static function dataRfc9421ParsedInput(): array
	{
		return [
			'plain'       => ['"@method" "@target-uri" "content-digest"', ['content-digest' => 'sha-256=:abc=:'], '/inbox?a=1'],
			'sf'          => ['"@method" "content-digest";sf "example-dict";sf', ['content-digest' => 'sha-256=:abc=:', 'example-dict' => 'a=1,   b=2'], '/inbox?a=1'],
			'key'         => ['"@method" "content-digest";key="sha-256"', ['content-digest' => 'sha-256=:abc=:'], '/inbox?a=1'],
			'query-param' => ['"@method" "@query-param";name="a" "@query-param";name="b"', [], '/inbox?a=1&b=two%20words'],
			'bs'          => ['"@method" "example-header";bs', ['example-header' => ['one, two', 'three']], '/inbox?a=1'],
		];
	}
}
