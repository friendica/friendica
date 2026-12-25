<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\ItemURI;
use Friendica\Delivery\Protocol\ActivityPub\Receiver;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Base\Util\JsonLD;
use Friendica\Base\Util\Strings;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

class MovePersonTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const UID = 1042;

	// The remote servers are IP literals from TEST-NET-2, they need no DNS entry
	private const OLD = 'https://198.51.100.1/users/alice';

	private const NEW = 'https://198.51.100.2/users/alice';

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		DI::config()->set('system', 'block_private_addresses', false);

		$this->createContact(self::OLD, 0);
		$this->createContact(self::OLD, self::UID, ['rel' => Contact::SHARING]);
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private function createContact(string $url, int $uid, array $fields = []): int
	{
		DI::dba()->insert('contact', $fields + [
			'uid'     => $uid,
			'name'    => 'alice',
			'nick'    => 'alice',
			'url'     => $url,
			'nurl'    => Strings::normaliseLink($url),
			'uri-id'  => ItemURI::getIdByURI($url),
			'network' => 'apub',
			// Both are set by default in the database
			'pending' => false,
			'blocked' => false,
			'created' => '2026-12-01 12:00:00',
		]);

		return DI::dba()->lastInsertId();
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	private function serveNewAccount(array $fields): void
	{
		$key   = openssl_pkey_get_details(openssl_pkey_new(['private_key_bits' => 2048]))['key'];
		$actor = json_encode($fields + [
			'@context'          => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
			'id'                => self::NEW,
			'type'              => 'Person',
			'preferredUsername' => 'alice',
			'name'              => 'alice',
			'url'               => self::NEW,
			'inbox'             => self::NEW . '/inbox',
			'outbox'            => self::NEW . '/outbox',
			'followers'         => self::NEW . '/followers',
			'publicKey'         => ['id' => self::NEW . '#main-key', 'owner' => self::NEW, 'publicKeyPem' => $key],
		]);

		$this->httpRequestHandler->setHandler(static fn (RequestInterface $request): PromiseInterface => Create::promiseFor(
			(string) $request->getUri() === self::NEW
				? new Response(200, ['Content-Type' => 'application/activity+json'], $actor)
				: new Response(404),
		));
	}

	private function followsNewAccount(): bool
	{
		return DI::dba()->exists('contact', ['uid' => self::UID, 'nurl' => Strings::normaliseLink(self::NEW), 'rel' => Contact::SHARING]);
	}

	private function move(): void
	{
		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => self::OLD . '#move',
			'type'     => 'Move',
			'actor'    => self::OLD,
			'object'   => ['id' => self::OLD, 'type' => 'Person'],
			'target'   => self::NEW,
		]);

		$trust_source = true;
		$object_data  = Receiver::prepareObjectData($activity, 0, true, $trust_source);

		self::assertTrue(Receiver::routeActivities($object_data, 'as:Move', true));
	}

	/**
	 * @return array<string, array{string|string[]}>
	 */
	public static function dataAlias(): array
	{
		return [
			'single'  => [self::OLD],
			'several' => [['https://198.51.100.3/users/alice', self::OLD]],
		];
	}

	/**
	 * @param string|string[] $alias
	 */
	#[DataProvider('dataAlias')]
	public function testFollowersMoveToAnAccountWithAlias(string|array $alias): void
	{
		$this->serveNewAccount(['alsoKnownAs' => $alias]);

		$this->move();

		self::assertTrue($this->followsNewAccount());
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function dataNoAlias(): array
	{
		return [
			'no alias'            => [[]],
			'empty alias'         => [['alsoKnownAs' => []]],
			'alias of another'    => [['alsoKnownAs' => ['https://198.51.100.1/users/bob']]],
			'alias as prefix'     => [['alsoKnownAs' => [self::OLD . '2']]],
			'actor of another id' => [['id' => 'https://198.51.100.2/users/bob', 'alsoKnownAs' => [self::OLD]]],
		];
	}

	/**
	 * @param array<string, mixed> $fields
	 */
	#[DataProvider('dataNoAlias')]
	public function testFollowersDoNotMoveWithoutAlias(array $fields): void
	{
		$this->serveNewAccount($fields);

		$this->move();

		self::assertFalse($this->followsNewAccount());
	}

	public function testStoredAccountDoesNotHideANewAlias(): void
	{
		$this->serveNewAccount([]);
		$this->move();
		self::assertFalse($this->followsNewAccount());

		$this->serveNewAccount(['alsoKnownAs' => [self::OLD]]);
		$this->move();
		self::assertTrue($this->followsNewAccount());
	}

	public function testUnreachableAccountIsNotFollowed(): void
	{
		$this->httpRequestHandler->setHandler(static fn (): PromiseInterface => Create::promiseFor(new Response(503)));

		$this->move();

		self::assertFalse($this->followsNewAccount());
	}

	public function testPendingFollowRequestIsNotAccepted(): void
	{
		$this->serveNewAccount(['alsoKnownAs' => self::OLD]);
		$this->createContact(self::NEW, 0);
		$cid = $this->createContact(self::NEW, self::UID, ['rel' => Contact::FOLLOWER, 'pending' => true, 'hub-verify' => self::NEW . '#follow']);

		$this->move();

		self::assertTrue(DI::dba()->exists('contact', ['id' => $cid, 'rel' => Contact::FOLLOWER, 'pending' => true]));
	}

	public function testAcceptedFollowerIsFollowedBack(): void
	{
		$this->serveNewAccount(['alsoKnownAs' => self::OLD]);
		$this->createContact(self::NEW, 0);
		$cid = $this->createContact(self::NEW, self::UID, ['rel' => Contact::FOLLOWER]);

		$this->move();

		self::assertTrue(DI::dba()->exists('contact', ['id' => $cid, 'rel' => Contact::FRIEND]));
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function dataUnwantedContact(): array
	{
		return [
			'old account blocked' => [self::OLD, 'blocked'],
			'new account blocked' => [self::NEW, 'blocked'],
			'old account ignored' => [self::OLD, 'readonly'],
			'new account ignored' => [self::NEW, 'readonly'],
		];
	}

	#[DataProvider('dataUnwantedContact')]
	public function testUnwantedContactIsNotFollowed(string $url, string $field): void
	{
		$this->serveNewAccount(['alsoKnownAs' => self::OLD]);
		$this->createContact(self::NEW, 0);
		$this->createContact(self::NEW, self::UID, ['rel' => Contact::NOTHING]);
		DI::dba()->update('contact', [$field => true], ['uid' => self::UID, 'nurl' => Strings::normaliseLink($url)]);

		$this->move();

		self::assertFalse($this->followsNewAccount());
	}
}
