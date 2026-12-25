<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Contact;

use Friendica\Delivery\Content\Contact\FollowTarget;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FollowTargetTest extends TestCase
{
	public static function dataMatches(): array
	{
		return [
			'feed'                       => [FollowTarget::Feed, ['network' => Protocol::FEED], true],
			'account instead of feed'    => [FollowTarget::Feed, ['network' => Protocol::ACTIVITYPUB], false],
			'nothing found'              => [FollowTarget::Feed, ['network' => Protocol::PHANTOM], false],
			'no network'                 => [FollowTarget::Feed, [], false],
			'video podcast as feed'      => [FollowTarget::Feed, ['network' => Protocol::FEED, 'media-type' => Item::PT_VIDEO], false],
			'YouTube feed as feed'       => [FollowTarget::Feed, ['network' => Protocol::FEED, 'media-type' => Item::PT_DOCUMENT], false],
			'audio podcast as feed'      => [FollowTarget::Feed, ['network' => Protocol::FEED, 'media-type' => Item::PT_AUDIO], true],
			'ActivityPub group'          => [FollowTarget::Group, ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_COMMUNITY], true],
			'Friendica group'            => [FollowTarget::Group, ['network' => Protocol::DFRN, 'account-type' => Contact::TYPE_COMMUNITY], true],
			'person instead of group'    => [FollowTarget::Group, ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_PERSON], false],
			'channel instead of group'   => [FollowTarget::Group, ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_COMMUNITY, 'media-type' => Item::PT_VIDEO], false],
			'feed instead of group'      => [FollowTarget::Group, ['network' => Protocol::FEED], false],
			'video channel'              => [FollowTarget::Video, ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_COMMUNITY, 'media-type' => Item::PT_VIDEO], true],
			'account on video platform'  => [FollowTarget::Video, ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_PERSON, 'media-type' => Item::PT_VIDEO], true],
			'video podcast'              => [FollowTarget::Video, ['network' => Protocol::FEED, 'media-type' => Item::PT_VIDEO], true],
			'YouTube feed'               => [FollowTarget::Video, ['network' => Protocol::FEED, 'media-type' => Item::PT_DOCUMENT], true],
			'news feed instead of video' => [FollowTarget::Video, ['network' => Protocol::FEED, 'media-type' => Item::PT_ARTICLE], false],
			'group instead of video'     => [FollowTarget::Video, ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_COMMUNITY], false],
		];
	}

	#[DataProvider('dataMatches')]
	public function testMatches(FollowTarget $target, array $probed, bool $expected): void
	{
		self::assertSame($expected, $target->matches($probed));
	}

	public function testFeedsAreFollowedAsFeeds(): void
	{
		self::assertSame(Protocol::FEED, FollowTarget::Feed->getNetwork());
	}

	public function testNetworkIsDetectedForGroupsAndVideos(): void
	{
		self::assertSame('', FollowTarget::Group->getNetwork());
		self::assertSame('', FollowTarget::Video->getNetwork());
	}
}
