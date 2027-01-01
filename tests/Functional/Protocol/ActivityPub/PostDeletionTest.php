<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\ItemURI;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Protocol\ActivityPub\Queue;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\JsonLD;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;

class PostDeletionTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const AUTHOR = 'https://friendica.local/profile/othercontact';

	private const GROUP = 'https://friendica.local/profile/selfcontact';

	private const SOMEBODY = 'https://friendica.local/profile/friendcontact';

	// The remote server is an IP literal from TEST-NET-2, it needs no DNS entry
	private const NOTE = 'https://198.51.100.1/objects/1';

	private const BOOST = 'https://198.51.100.1/activities/boost';

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		$this->answerWith(404);

		DI::config()->set('system', 'block_private_addresses', false);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	private function answerWith(int $status): void
	{
		$this->httpRequestHandler->setHandler(static fn (): PromiseInterface => Create::promiseFor(new Response($status)));
	}

	/**
	 * @param array<string, mixed>|string $object
	 */
	private static function receive(string $type, string $actor, array|string $object): void
	{
		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => 'https://friendica.local/activities/received/1',
			'type'     => $type,
			'actor'    => $actor,
			'object'   => $object,
		]);

		Receiver::processActivity($activity, '', 0, true, true, [$actor]);
	}

	public static function dataStoredPost(): array
	{
		return [
			'author'   => [self::AUTHOR, true],
			'group'    => [self::GROUP, true],
			'somebody' => [self::SOMEBODY, false],
		];
	}

	#[DataProvider('dataStoredPost')]
	public function testGroupPostIsDeletedByItsAuthorOrTheGroup(string $actor, bool $expected): void
	{
		// Every copy of this post is authored by othercontact
		foreach (['post', 'post-user', 'post-thread', 'post-thread-user'] as $table) {
			DBA::update($table, ['owner-id' => 3048], ['uri-id' => 20003]); // selfcontact (public)
		}

		self::receive('Delete', $actor, ['id' => 'https://friendica.local/objects/3', 'type' => 'Tombstone']);

		self::assertSame(!$expected, DBA::exists('post-user', ['uri-id' => 20003, 'deleted' => false]));
	}

	public static function dataWaitingActivity(): array
	{
		$tombstone = ['id' => self::NOTE, 'type' => 'Tombstone'];

		return [
			'tombstone'      => [self::AUTHOR, $tombstone, self::NOTE, self::AUTHOR, true],
			'plain-url'      => [self::AUTHOR, self::NOTE, self::NOTE, self::AUTHOR, true],
			'sent-by-group'  => [self::AUTHOR, $tombstone, self::NOTE, self::GROUP, true],
			'by-group'       => [self::GROUP, $tombstone, self::NOTE, self::GROUP, true],
			'own-boost'      => [self::AUTHOR, ['id' => self::BOOST, 'type' => 'Tombstone'], 'https://198.51.100.2/objects/1', self::AUTHOR, true],
			'other-post'     => [self::AUTHOR, ['id' => self::NOTE . '1', 'type' => 'Tombstone'], self::NOTE, self::AUTHOR, false],
			'somebody'       => [self::SOMEBODY, $tombstone, self::NOTE, self::AUTHOR, false],
			'somebody-plain' => [self::SOMEBODY, self::NOTE, self::NOTE, self::AUTHOR, false],
		];
	}

	/**
	 * @param array<string, string>|string $object
	 */
	#[DataProvider('dataWaitingActivity')]
	public function testDeletionRemovesTheWaitingActivitiesOfItsActor(string $actor, array|string $object, string $waitingObject, string $waitingActor, bool $expected): void
	{
		Queue::add([
			'id'          => self::BOOST,
			'object_id'   => $waitingObject,
			'object_type' => 'as:Note',
			'actor'       => $waitingActor,
			'author'      => self::AUTHOR,
			'reply-to-id' => 'https://198.51.100.3/objects/parent',
		], 'as:Create', 0, '', true, true);

		self::receive('Delete', $actor, $object);

		self::assertSame(!$expected, DBA::exists('inbox-entry', ['activity-id' => self::BOOST]));
	}

	public static function dataUndoneActivity(): array
	{
		return [
			'like'     => ['Like', self::NOTE, self::AUTHOR, false, true],
			'boost'    => ['Announce', self::NOTE, self::AUTHOR, false, true],
			'follow'   => ['Follow', self::GROUP, self::AUTHOR, false, true],
			'block'    => ['Block', self::GROUP, self::AUTHOR, false, true],
			'url-only' => ['Like', self::NOTE, self::AUTHOR, true, true],
			'somebody' => ['Like', self::NOTE, self::SOMEBODY, false, false],
		];
	}

	#[DataProvider('dataUndoneActivity')]
	public function testUndoRemovesTheWaitingActivityOfItsActor(string $type, string $object, string $actor, bool $urlOnly, bool $expected): void
	{
		DBA::insert('apcontact', ['url' => self::GROUP, 'uri-id' => ItemURI::getIdByURI(self::GROUP), 'type' => 'Person'], Database::INSERT_IGNORE);

		Queue::add([
			'id'          => self::BOOST,
			'object_id'   => $object,
			'object_type' => 'as:Note',
			'actor'       => self::AUTHOR,
		], 'as:' . $type, 0, '', true, true);

		self::receive('Undo', $actor, $urlOnly ? self::BOOST : ['id' => self::BOOST, 'type' => $type, 'actor' => self::AUTHOR, 'object' => $object]);

		self::assertSame(!$expected, DBA::exists('inbox-entry', ['activity-id' => self::BOOST]));
	}

	public static function dataWaitingActivityOfAccount(): array
	{
		$local = 'https://friendica.local/activities/2';

		return [
			'own-post'      => [self::AUTHOR, $local, 'https://friendica.local/objects/new', self::AUTHOR, self::AUTHOR, true],
			'own-boost'     => [self::AUTHOR, $local, self::NOTE, self::AUTHOR, self::AUTHOR, true],
			'sent-by-group' => [self::AUTHOR, self::BOOST, 'https://friendica.local/objects/new', self::GROUP, self::AUTHOR, true],
			'other-account' => [self::AUTHOR, $local, 'https://friendica.local/objects/new', self::SOMEBODY, self::SOMEBODY, false],
			'by-somebody'   => [self::SOMEBODY, $local, 'https://friendica.local/objects/new', self::AUTHOR, self::AUTHOR, false],
		];
	}

	#[DataProvider('dataWaitingActivityOfAccount')]
	public function testAccountDeletionRemovesItsWaitingActivities(string $actor, string $id, string $object, string $waitingActor, string $waitingAuthor, bool $expected): void
	{
		Queue::add([
			'id'          => $id,
			'object_id'   => $object,
			'object_type' => 'as:Note',
			'actor'       => $waitingActor,
			'author'      => $waitingAuthor,
			'content'     => 'A post that mentions ' . self::AUTHOR,
		], 'as:Create', 0, '', true, true);

		self::receive('Delete', $actor, ['id' => self::AUTHOR, 'type' => 'Person']);

		self::assertSame(!$expected, DBA::exists('inbox-entry', ['activity-id' => $id]));
	}

	public static function dataStatus(): array
	{
		return [
			'unauthorized' => [401, true],
			'forbidden'    => [403, false],
			'not-found'    => [404, true],
			'gone'         => [410, true],
			'server-error' => [500, false],
		];
	}

	#[DataProvider('dataStatus')]
	public function testStatusOfAnActivityThatIsGone(int $status, bool $expected): void
	{
		$this->answerWith($status);

		self::assertSame($expected, Processor::isActivityGone(self::NOTE));
	}
}
