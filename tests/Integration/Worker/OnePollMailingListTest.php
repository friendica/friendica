<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Worker;

use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Circle;
use Friendica\Model\Contact;
use Friendica\Test\FixtureTestCase;
use Friendica\Worker\OnePoll;
use ReflectionMethod;

class OnePollMailingListTest extends FixtureTestCase
{
	private const UID       = 1042;
	private const OTHER_UID = 1043;

	private const ADDR = 'alice@mail.example';

	// Contacts of the same address
	private const CONTACT        = 3922;
	private const PUBLIC_CONTACT = 3923;
	private const OTHER_CONTACT  = 3924;

	// Circles of the user from the API fixture
	private const CIRCLE       = 701;
	private const GROUP_CIRCLE = 702;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../Fixtures/media-type/fixture.php', DI::dba());

		DBA::update('contact', ['addr' => self::ADDR], ['id' => [self::CONTACT, self::PUBLIC_CONTACT]]);

		DBA::insert('user', ['uid' => self::OTHER_UID, 'username' => 'Other', 'nickname' => 'other', 'guid' => 'mailing-list-1043', 'verified' => true]);
		DBA::insert('contact', [
			'id'           => self::OTHER_CONTACT,
			'uid'          => self::OTHER_UID,
			'uri-id'       => 20931,
			'name'         => 'alice',
			'nick'         => 'alice',
			'url'          => 'mailto:' . self::ADDR,
			'nurl'         => 'mailto:' . self::ADDR,
			'addr'         => self::ADDR,
			'network'      => Protocol::MAIL,
			'contact-type' => Contact::TYPE_PERSON,
			'rel'          => Contact::FRIEND,
			'pending'      => false,
			'blocked'      => false,
		]);

		DBA::update('user', ['def_gid' => self::CIRCLE], ['uid' => self::UID]);
		DI::pConfig()->set(self::UID, 'system', 'default-group-gid', self::GROUP_CIRCLE);
	}

	private function getMailingList(int $uid, string $addr): array
	{
		return (new ReflectionMethod(OnePoll::class, 'getMailingList'))->invoke(null, $uid, $addr);
	}

	/**
	 * Handles a received mail
	 *
	 * @param string $list Address of the mailing list, empty for other mails
	 */
	private function receiveMail(int $uid, string $list, string $sender): void
	{
		(new ReflectionMethod(OnePoll::class, 'updateMailingListType'))->invoke(null, $uid, $this->getMailingList($uid, $list), $sender);
	}

	private function assertContactType(int $expected, int $id): void
	{
		$contact = DBA::selectFirst('contact', ['contact-type', 'prv'], ['id' => $id]);

		self::assertSame($expected, (int) $contact['contact-type']);
		self::assertSame($expected === Contact::TYPE_COMMUNITY, (bool) $contact['prv']);
	}

	private function isMember(int $circle): bool
	{
		return DBA::exists('group_member', ['gid' => $circle, 'contact-id' => self::CONTACT]);
	}

	public function testMailingListIsTheContactOfTheUser(): void
	{
		self::assertSame(self::CONTACT, (int) $this->getMailingList(self::UID, self::ADDR)['id']);
		self::assertSame(self::OTHER_CONTACT, (int) $this->getMailingList(self::OTHER_UID, self::ADDR)['id']);
		self::assertSame([], $this->getMailingList(self::UID, 'unknown@mail.example'));
		self::assertSame([], $this->getMailingList(self::UID, ''));
	}

	public function testBlockedContactIsNoMailingList(): void
	{
		DBA::update('contact', ['blocked' => true], ['id' => self::CONTACT]);

		self::assertSame([], $this->getMailingList(self::UID, self::ADDR));
	}

	public function testDetectionDoesNotChangeContactsOfOtherUsers(): void
	{
		$this->receiveMail(self::UID, self::ADDR, 'bob@mail.example');

		$this->assertContactType(Contact::TYPE_COMMUNITY, self::CONTACT);
		$this->assertContactType(Contact::TYPE_COMMUNITY, self::PUBLIC_CONTACT);
		$this->assertContactType(Contact::TYPE_PERSON, self::OTHER_CONTACT);
	}

	public function testListThatIsTheSenderStaysAMailingList(): void
	{
		$this->receiveMail(self::UID, self::ADDR, self::ADDR);
		$this->receiveMail(self::UID, self::ADDR, self::ADDR);

		$this->assertContactType(Contact::TYPE_COMMUNITY, self::CONTACT);
	}

	public function testPersonalMailRevertsTheDetection(): void
	{
		$this->receiveMail(self::UID, self::ADDR, 'bob@mail.example');
		$this->receiveMail(self::UID, '', 'bob@mail.example');
		$this->assertContactType(Contact::TYPE_COMMUNITY, self::CONTACT);

		$this->receiveMail(self::UID, '', self::ADDR);

		$this->assertContactType(Contact::TYPE_PERSON, self::CONTACT);
		$this->assertContactType(Contact::TYPE_PERSON, self::PUBLIC_CONTACT);
	}

	public function testPublicContactIsKeptForOtherSubscribers(): void
	{
		$this->receiveMail(self::UID, self::ADDR, 'bob@mail.example');
		$this->receiveMail(self::OTHER_UID, self::ADDR, 'bob@mail.example');
		$this->receiveMail(self::UID, '', self::ADDR);

		$this->assertContactType(Contact::TYPE_PERSON, self::CONTACT);
		$this->assertContactType(Contact::TYPE_COMMUNITY, self::OTHER_CONTACT);
		$this->assertContactType(Contact::TYPE_COMMUNITY, self::PUBLIC_CONTACT);
	}

	public function testMailingListIsMovedToTheGroupCircle(): void
	{
		DBA::insert('group_member', ['gid' => self::CIRCLE, 'contact-id' => self::CONTACT]);

		$this->receiveMail(self::UID, self::ADDR, 'bob@mail.example');
		self::assertFalse($this->isMember(self::CIRCLE));
		self::assertTrue($this->isMember(self::GROUP_CIRCLE));

		$this->receiveMail(self::UID, '', self::ADDR);
		self::assertTrue($this->isMember(self::CIRCLE));
		self::assertFalse($this->isMember(self::GROUP_CIRCLE));
	}

	public function testMailingListStaysInTheDefaultCircleWhenTheGroupCircleIsDeleted(): void
	{
		DBA::insert('group_member', ['gid' => self::CIRCLE, 'contact-id' => self::CONTACT]);
		Circle::remove(self::GROUP_CIRCLE);

		$this->receiveMail(self::UID, self::ADDR, 'bob@mail.example');

		self::assertTrue($this->isMember(self::CIRCLE));
		self::assertFalse($this->isMember(self::GROUP_CIRCLE));
	}

	public function testMailingListOutsideOfTheDefaultCircleIsNotAdded(): void
	{
		$this->receiveMail(self::UID, self::ADDR, 'bob@mail.example');

		self::assertFalse($this->isMember(self::GROUP_CIRCLE));
	}
}
