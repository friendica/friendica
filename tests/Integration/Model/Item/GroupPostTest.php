<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Item;

use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Tag;
use Friendica\Test\FixtureTestCase;

class GroupPostTest extends FixtureTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../../Fixtures/media-type/fixture.php', DI::dba());
	}

	public function testPostWithGroupAudienceIsGroupPost(): void
	{
		$url = 'https://social.example/groups/subscribed';
		Tag::store(20900, Tag::AUDIENCE, $url, $url);

		self::assertTrue(Item::isGroupPost(20900));
	}

	public function testPostToMailingListIsDeliveredDirectly(): void
	{
		$url = 'mailto:list@lists.example';
		Tag::store(20900, Tag::AUDIENCE, $url, $url);

		self::assertFalse(Item::isGroupPost(20900));
	}
}
