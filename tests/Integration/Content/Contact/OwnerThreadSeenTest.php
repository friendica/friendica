<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\Contact;

use Friendica\Domain\Contact\Repository\OwnerThreads;
use Friendica\Delivery\Content\Contact\Service\OwnerThreadSeen;
use Friendica\DI;
use Friendica\Test\FixtureTestCase;

class OwnerThreadSeenTest extends FixtureTestCase
{
	private const UID = 1042;

	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../../Fixtures/media-type/fixture.php', DI::dba());
		$this->loadFixture(__DIR__ . '/../../../Fixtures/feeds/fixture.php', DI::dba());
	}

	public function testOnlyTheGivenPostsAreMarkedAsSeen(): void
	{
		$threads = $this->dice->create(OwnerThreads::class);
		self::assertEqualsCanonicalizing([20910, 20913], $threads->getUnseen(self::UID, [20910, 20913]));

		$this->dice->create(OwnerThreadSeen::class)->markPostsSeen(self::UID, [20910]);

		self::assertSame([20913], $threads->getUnseen(self::UID, [20910, 20913]));
	}

	public function testNothingIsMarkedWithoutPosts(): void
	{
		$this->dice->create(OwnerThreadSeen::class)->markPostsSeen(self::UID, []);

		self::assertEqualsCanonicalizing([20910, 20913], $this->dice->create(OwnerThreads::class)->getUnseen(self::UID, [20910, 20913]));
	}
}
