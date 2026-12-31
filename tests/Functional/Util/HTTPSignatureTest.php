<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Util;

use Friendica\DI;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\HTTPSignature;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

class HTTPSignatureTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// IP host: the HTTP client drops unresolvable host names before the mock handler.
	private const ACTOR = 'https://192.0.2.10/users/alice';

	private const OTHER_ADDRESS = 'https://192.0.2.10/documents/1';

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

	/**
	 * @return array{string, string} Private and public key
	 */
	private static function keyPair(): array
	{
		$key = openssl_pkey_new(['private_key_bits' => 2048]);
		openssl_pkey_export($key, $privateKey);

		return [$privateKey, openssl_pkey_get_details($key)['key']];
	}

	/**
	 * Answers the given URLs with the document of the actor, everything else with 401
	 *
	 * @param array<string, string> $publicKeys Public key per URL
	 */
	private function serveActor(array $publicKeys): void
	{
		$this->httpRequestHandler->setHandler(static function (RequestInterface $request) use ($publicKeys): PromiseInterface {
			$publicKey = $publicKeys[(string) $request->getUri()] ?? null;

			return Create::promiseFor(is_null($publicKey) ? new Response(401) : new Response(200, ['Content-Type' => 'application/activity+json'], json_encode([
				'@context'  => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
				'id'        => self::ACTOR,
				'type'      => 'Person',
				'inbox'     => self::ACTOR . '/inbox',
				'publicKey' => ['id' => self::ACTOR . '#main-key', 'owner' => self::ACTOR, 'publicKeyPem' => $publicKey],
			])));
		});
	}

	private function getSigner(string $keyId, string $privateKey): string|false|null
	{
		$body   = json_encode(['@context' => 'https://www.w3.org/ns/activitystreams', 'id' => self::ACTOR . '/likes/1', 'type' => 'Like', 'actor' => self::ACTOR, 'object' => 'https://192.0.2.20/objects/1']);
		$date   = gmdate('D, d M Y H:i:s \G\M\T');
		$digest = 'SHA-256=' . base64_encode(hash('sha256', $body, true));
		$method = strtolower(DI::args()->getMethod());

		openssl_sign("(request-target): $method /inbox\nhost: friendica.local\ndate: $date\ndigest: $digest", $signature, $privateKey, OPENSSL_ALGO_SHA256);

		return HTTPSignature::getSigner($body, [
			'REQUEST_URI'    => '/inbox',
			'HTTP_HOST'      => 'friendica.local',
			'HTTP_DATE'      => $date,
			'HTTP_DIGEST'    => $digest,
			'HTTP_SIGNATURE' => 'keyId="' . $keyId . '",algorithm="rsa-sha256",headers="(request-target) host date digest",signature="' . base64_encode($signature) . '"',
		]);
	}

	public function testKeyOfTheActorIsAccepted(): void
	{
		[$privateKey, $publicKey] = self::keyPair();
		$this->serveActor([self::ACTOR => $publicKey]);

		self::assertSame(self::ACTOR, $this->getSigner(self::ACTOR . '#main-key', $privateKey));
	}

	public function testKeyPathIsAcceptedWhenTheActorNeedsASignedRequest(): void
	{
		[$privateKey, $publicKey] = self::keyPair();
		$this->serveActor([self::ACTOR . '/main-key' => $publicKey]);

		self::assertSame(self::ACTOR, $this->getSigner(self::ACTOR . '/main-key', $privateKey));
	}

	public function testActorUnderAnotherAddressIsAcceptedWithItsOwnKey(): void
	{
		[$privateKey, $publicKey] = self::keyPair();
		$this->serveActor([self::ACTOR => $publicKey, self::OTHER_ADDRESS => $publicKey]);

		self::assertSame(self::ACTOR, $this->getSigner(self::OTHER_ADDRESS, $privateKey));
	}

	public function testKeyIsTakenFromTheActor(): void
	{
		[, $publicKey]            = self::keyPair();
		[$otherKey, $otherPublic] = self::keyPair();
		$this->serveActor([self::ACTOR => $publicKey, self::OTHER_ADDRESS => $otherPublic]);

		self::assertFalse($this->getSigner(self::OTHER_ADDRESS, $otherKey));
	}
}
