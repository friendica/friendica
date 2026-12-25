<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\User;

use Friendica\Core\Protocol;
use Friendica\Core\Worker\Enum\NotifierCommand;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\ItemURI;
use Friendica\Model\User;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\RecordingHttpClient;
use Friendica\User\AccountMove\AccountMover;
use Friendica\User\AccountMove\Enum\MoveResult;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Strings;
use Friendica\Worker\APDelivery;
use Friendica\Worker\Notifier;
use PHPUnit\Framework\Attributes\DataProvider;

final class AccountMoverTest extends FixtureTestCase
{
	private const UID    = 1042;
	private const TARGET = 'https://remote.example/users/new';
	private const INBOX  = 'https://follower.example/inbox';

	private RecordingHttpClient $client;
	private AccountMover $mover;
	private string $ownUrl;

	protected function setUp(): void
	{
		parent::setUp();

		$this->dice = $this->dice->addRule(ICanSendHttpRequests::class, ['instanceOf' => RecordingHttpClient::class]);
		DI::init($this->dice, true);

		$client = DI::httpClient();
		self::assertInstanceOf(RecordingHttpClient::class, $client);
		$this->client = $client;
		$this->mover  = $this->dice->create(AccountMover::class);
		$this->ownUrl = User::getOwnerDataById(self::UID)['url'];
	}

	/** @param string|string[]|null $aliases */
	private function serveTarget(string|array|null $aliases, string $id = self::TARGET): void
	{
		$actor = [
			'@context'          => 'https://www.w3.org/ns/activitystreams',
			'id'                => $id,
			'type'              => 'Person',
			'preferredUsername' => 'new',
			'inbox'             => self::TARGET . '/inbox',
			'outbox'            => self::TARGET . '/outbox',
			'followers'         => self::TARGET . '/followers',
			'url'               => $id,
		];
		if ($aliases !== null) {
			$actor['alsoKnownAs'] = $aliases;
		}

		$this->client->objects[self::TARGET] = $actor;
	}

	/** @return string[] */
	private function queuedParameters(string $command): array
	{
		return array_column(DI::dba()->selectToArray('workerqueue', ['parameter'], ['command' => $command]), 'parameter');
	}

	public function testMoveStoresTargetAndNotifiesFollowers(): void
	{
		$this->serveTarget(['https://other.example/users/old', $this->ownUrl]);

		self::assertSame(MoveResult::Started, $this->mover->move(self::UID, ' ' . self::TARGET . ' '));

		self::assertSame(self::TARGET, User::getMovedTo(self::UID));
		self::assertSame(self::TARGET, Transmitter::getProfile(self::UID)['movedTo']);
		self::assertSame(self::TARGET, Transmitter::getProfile(self::UID, false)['movedTo']);
		self::assertSame([json_encode([NotifierCommand::Move->value, self::UID])], $this->queuedParameters('Notifier'));
	}

	public function testSingleAliasIsAccepted(): void
	{
		$this->serveTarget($this->ownUrl);

		self::assertSame(MoveResult::Started, $this->mover->move(self::UID, self::TARGET));
	}

	/** @return array<string, array{string[]|null}> */
	public static function missingAliasProvider(): array
	{
		return [
			'no aliases'    => [null],
			'another alias' => [['https://other.example/users/old']],
		];
	}

	/** @param string[]|null $aliases */
	#[DataProvider('missingAliasProvider')]
	public function testMoveNeedsAlias(?array $aliases): void
	{
		$this->serveTarget($aliases);

		self::assertSame(MoveResult::NotAliased, $this->mover->move(self::UID, self::TARGET));
		$this->assertNotMoved();
	}

	/** @return array<string, array{string}> */
	public static function invalidAddressProvider(): array
	{
		return [
			'empty'       => [''],
			'text'        => ['no address'],
			'other URL'   => ['ftp://remote.example/users/new'],
			'broken URL'  => ['https://'],
			'unreachable' => ['https://gone.example/users/new'],
		];
	}

	#[DataProvider('invalidAddressProvider')]
	public function testMoveNeedsReachableAccount(string $address): void
	{
		self::assertSame(MoveResult::NotFound, $this->mover->move(self::UID, $address));
		$this->assertNotMoved();
	}

	public function testDeliveredMoveNamesOldAndNewAccount(): void
	{
		$this->serveTarget([$this->ownUrl]);
		$this->mover->move(self::UID, self::TARGET);

		APDelivery::execute(NotifierCommand::Move->value, 0, self::INBOX, self::UID);

		$activity = $this->client->posts[self::INBOX][0];
		self::assertSame('Move', $activity['type']);
		self::assertSame($this->ownUrl, $activity['actor']);
		self::assertSame($this->ownUrl, $activity['object']);
		self::assertSame(self::TARGET, $activity['target']);
		self::assertSame([Transmitter::getProfile(self::UID)['followers']], $activity['to']);
	}

	public function testNotifierQueuesFollowersOnly(): void
	{
		$this->createContact('follower', Contact::FOLLOWER);
		$this->createContact('sharing', Contact::SHARING);

		DI::appHelper()->setQueue(['created' => DateTimeFormat::utcNow()]);
		Notifier::execute(NotifierCommand::Move->value, self::UID);

		$queued = $this->queuedParameters('APDelivery');
		self::assertCount(1, $queued);

		$parameters = json_decode($queued[0], true);
		self::assertSame([NotifierCommand::Move->value, 0, 'https://follower.example/inbox', self::UID], array_slice($parameters, 0, 4));
	}

	public function testCancelledMoveIsNotDelivered(): void
	{
		$this->serveTarget([$this->ownUrl]);
		$this->mover->move(self::UID, self::TARGET);

		$this->mover->cancel(self::UID);
		APDelivery::execute(NotifierCommand::Move->value, 0, self::INBOX, self::UID);

		self::assertSame([], $this->client->posts);
		self::assertArrayNotHasKey('movedTo', Transmitter::getProfile(self::UID));
		self::assertSame([json_encode([self::UID])], $this->queuedParameters('ProfileUpdate'));
	}

	private function createContact(string $name, int $relation): void
	{
		$url    = 'https://' . $name . '.example/users/' . $name;
		$uri_id = ItemURI::insert(['uri' => $url]);
		$fields = ['uri-id' => $uri_id, 'url' => $url, 'nurl' => Strings::normaliseLink($url), 'nick' => $name, 'name' => $name, 'network' => Protocol::ACTIVITYPUB, 'pending' => false, 'blocked' => false, 'created' => DateTimeFormat::utcNow()];

		DBA::insert('contact', $fields + ['uid' => 0]);
		DBA::insert('contact', $fields + ['uid' => self::UID, 'rel' => $relation]);
		DBA::insert('apcontact', ['url' => $url, 'uri-id' => $uri_id, 'type' => 'Person', 'inbox' => 'https://' . $name . '.example/inbox', 'updated' => DateTimeFormat::utcNow(), 'pubkey' => 'key']);
	}

	private function assertNotMoved(): void
	{
		self::assertSame('', User::getMovedTo(self::UID));
		self::assertSame([], $this->queuedParameters('Notifier'));
	}
}
