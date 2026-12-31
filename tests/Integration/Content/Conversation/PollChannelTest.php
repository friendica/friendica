<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\Conversation;

use Friendica\Content\Conversation\Entity\Channel as ChannelEntity;
use Friendica\Content\Conversation\Factory\Channel;
use Friendica\Model\Post\Engagement;
use Friendica\Model\Post\Question;
use Friendica\Test\FixtureTestCase;

class PollChannelTest extends FixtureTestCase
{
	private const UID = 1042;

	// Post 20007 of the fixture is a remote post without media
	private const URI_ID = 20007;

	public function testPostsWithPollsHaveThePollMediaType(): void
	{
		Question::update(self::URI_ID, ['multiple' => false]);

		self::assertSame(Engagement::MEDIA_POLL, Engagement::getMediaType(self::URI_ID) & Engagement::MEDIA_POLL);
	}

	public function testPostsWithoutPollsDontHaveThePollMediaType(): void
	{
		self::assertSame(0, Engagement::getMediaType(self::URI_ID) & Engagement::MEDIA_POLL);
	}

	public function testPollChannelIsAvailable(): void
	{
		$factory = $this->dice->create(Channel::class);

		$codes = array_map(fn (ChannelEntity $channel): string => $channel->code, iterator_to_array($factory->getTimelines(self::UID)));

		self::assertContains(ChannelEntity::POLL, $codes);
		self::assertTrue($factory->isTimeline(ChannelEntity::POLL));
	}
}
