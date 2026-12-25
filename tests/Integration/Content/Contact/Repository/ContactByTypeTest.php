<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\Contact\Repository;

use Friendica\Content\Contact\Repository\ContactByType;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Test\FixtureTestCase;

class ContactByTypeTest extends FixtureTestCase
{
	private const UID = 1042;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../../../Fixtures/media-type/fixture.php', DI::dba());
	}

	/**
	 * @param array $contacts Contacts in the format of ContactByType::selectForUser()
	 *
	 * @return int[] Public contact ids
	 */
	private function getPublicIds(array $contacts): array
	{
		return array_map(intval(...), array_column($contacts, 'pid'));
	}

	public function testFeedsWithoutVideosContainArticlesAndAudio(): void
	{
		$pids = $this->getPublicIds($this->dice->create(ContactByType::class)->selectFeedsForUser(self::UID, false));

		self::assertContains(3901, $pids);
		self::assertContains(3903, $pids);
		self::assertNotContains(3905, $pids);
		self::assertNotContains(3907, $pids);
	}

	public function testVideoFeedsContainVideosAndEmbeddedVideos(): void
	{
		$pids = $this->getPublicIds($this->dice->create(ContactByType::class)->selectFeedsForUser(self::UID, true));

		self::assertEqualsCanonicalizing([3905, 3907], $pids);
	}

	public function testContactsAreSelectedByMediaType(): void
	{
		$pids = $this->getPublicIds($this->dice->create(ContactByType::class)->selectForUser(self::UID, [Contact::TYPE_COMMUNITY], true, true, true, ContactByType::VIDEO_MEDIA_TYPES));

		self::assertSame([3909], $pids);
	}

	public function testGroupsContainMailingListsButNoMailPersons(): void
	{
		$pids = $this->getPublicIds($this->dice->create(ContactByType::class)->selectForUser(self::UID, [Contact::TYPE_COMMUNITY], true, true, true));

		self::assertContains(3911, $pids);
		self::assertContains(3921, $pids);
		self::assertNotContains(3909, $pids);
		self::assertNotContains(3923, $pids);
	}

	public function testPublicContactsAreSelectedByMediaType(): void
	{
		$pids = $this->getPublicIds($this->dice->create(ContactByType::class)->selectPublicForUser(self::UID, [3911, 3913], [Contact::TYPE_COMMUNITY], ContactByType::VIDEO_MEDIA_TYPES));

		self::assertSame([3913], $pids);
	}
}
