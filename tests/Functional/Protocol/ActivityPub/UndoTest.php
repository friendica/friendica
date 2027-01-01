<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\ItemURI;
use Friendica\Protocol\ActivityPub\Queue;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\JsonLD;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An Undo that only contains the id of the undone activity
 */
class UndoTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const ACTOR = 'https://friendica.local/profile/mutualcontact';

	private const SOMEBODY = 'https://friendica.local/profile/othercontact';

	// The remote server is an IP literal from TEST-NET-2, it needs no DNS entry
	private const ACTIVITY = 'https://198.51.100.1/activities/1';

	private const ACTOR_CONTACT = 3046; // mutualcontact (selfcontact)

	private const ACTOR_PUBLIC_CONTACT = 3047; // mutualcontact (public)

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		$this->answerWith(null);

		DI::config()->set('system', 'block_private_addresses', false);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	/**
	 * Sets the type of the object that the remote server delivers for the undone activity, null means "not found"
	 */
	private function answerWith(?string $type): void
	{
		$response = static fn (): Response => $type === null ? new Response(404) : new Response(200, ['Content-Type' => 'application/activity+json'], (string) json_encode([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => self::ACTIVITY,
			'type'     => $type,
			'object'   => 'https://198.51.100.1/objects/1',
		]));

		$this->httpRequestHandler->setHandler(static fn (): PromiseInterface => Create::promiseFor($response()));
	}

	/**
	 * @param array<string, string>|string $object
	 */
	private static function receiveUndo(string $actor, array|string $object = self::ACTIVITY): void
	{
		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => 'https://friendica.local/activities/undo/1',
			'type'     => 'Undo',
			'actor'    => $actor,
			'object'   => $object,
		]);

		Receiver::processActivity($activity, '', 0, true, true, [$actor]);
	}

	private static function storePost(int $gravity, int $verb): int
	{
		$post = [
			'uri-id'        => ItemURI::insert(['uri' => self::ACTIVITY, 'guid' => 'undo-by-id-test-guid']),
			'parent-uri-id' => 20001,
			'thr-parent-id' => 20001,
			'gravity'       => $gravity,
			'network'       => Protocol::ACTIVITYPUB,
			'owner-id'      => self::ACTOR_PUBLIC_CONTACT,
			'author-id'     => self::ACTOR_PUBLIC_CONTACT,
			'causer-id'     => self::ACTOR_PUBLIC_CONTACT,
			'vid'           => $verb,
			'private'       => Item::PUBLIC,
			'visible'       => 1,
			'deleted'       => 0,
		];
		DBA::insert('post', $post);
		DBA::insert('post-user', $post + ['uid' => 0, 'contact-id' => self::ACTOR_PUBLIC_CONTACT]);

		return $post['uri-id'];
	}

	private static function isDeleted(int $uri_id): bool
	{
		return DBA::exists('post-user', ['uri-id' => $uri_id, 'deleted' => true]);
	}

	/** @return array<string, array{?string}> */
	public static function dataAnswerOfTheServer(): array
	{
		return [
			'not-found' => [null],
			'tombstone' => ['Tombstone'],
			'like'      => ['Like'],
			'announce'  => ['Announce'],
			'follow'    => ['Follow'],
		];
	}

	#[DataProvider('dataAnswerOfTheServer')]
	public function testActivityIsUndone(?string $type): void
	{
		$this->answerWith($type);
		$uri_id = self::storePost(Item::GRAVITY_ACTIVITY, 401); // like

		self::receiveUndo(self::ACTOR);

		self::assertTrue(self::isDeleted($uri_id));
	}

	public function testActivityIsUndoneWithoutTheEmbeddedActor(): void
	{
		$uri_id = self::storePost(Item::GRAVITY_ACTIVITY, 401); // like

		self::receiveUndo(self::ACTOR, ['id' => self::ACTIVITY, 'type' => 'Like', 'object' => 'https://friendica.local/objects/1']);

		self::assertTrue(self::isDeleted($uri_id));
	}

	public function testActivityOfSomebodyElseIsKept(): void
	{
		$uri_id = self::storePost(Item::GRAVITY_ACTIVITY, 401); // like

		self::receiveUndo(self::SOMEBODY);

		self::assertFalse(self::isDeleted($uri_id));
	}

	public function testPostIsKept(): void
	{
		$uri_id = self::storePost(Item::GRAVITY_COMMENT, 400); // post

		self::receiveUndo(self::ACTOR);

		self::assertFalse(self::isDeleted($uri_id));
	}

	#[DataProvider('dataAnswerOfTheServer')]
	public function testFollowIsUndone(?string $type): void
	{
		$this->answerWith($type);
		DBA::update('contact', ['hub-verify' => self::ACTIVITY], ['id' => self::ACTOR_CONTACT]);

		self::receiveUndo(self::ACTOR);

		self::assertSame(Contact::SHARING, DBA::selectFirst('contact', ['rel'], ['id' => self::ACTOR_CONTACT])['rel']);
	}

	/** @return array<string, array{string, string}> */
	public static function dataForeignFollow(): array
	{
		return [
			'somebody-else'  => [self::SOMEBODY, self::ACTIVITY],
			'other-activity' => [self::ACTOR, 'https://198.51.100.1/activities/2'],
		];
	}

	#[DataProvider('dataForeignFollow')]
	public function testFollowIsKept(string $actor, string $follow): void
	{
		DBA::update('contact', ['hub-verify' => $follow], ['id' => self::ACTOR_CONTACT]);

		self::receiveUndo($actor);

		self::assertSame(Contact::FRIEND, DBA::selectFirst('contact', ['rel'], ['id' => self::ACTOR_CONTACT])['rel']);
	}

	public function testQueuedUndoIsProcessed(): void
	{
		DI::config()->set('system', 'decoupled_receiver', true);
		$uri_id = self::storePost(Item::GRAVITY_ACTIVITY, 401); // like

		self::receiveUndo(self::ACTOR);
		$entry = DBA::selectFirst('inbox-entry', ['id'], ['type' => 'as:Undo', 'object-id' => self::ACTIVITY]);
		self::assertFalse(self::isDeleted($uri_id));

		Queue::process($entry['id']);

		self::assertTrue(self::isDeleted($uri_id));
		self::assertFalse(DBA::exists('inbox-entry', ['id' => $entry['id']]));
	}
}
