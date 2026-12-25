<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Content\Contact;

use Friendica\Delivery\Content\Contact\FollowTarget;
use Friendica\Delivery\Content\Contact\FollowTargetCheck;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class FollowTargetCheckTest extends FixtureTestCase
{
	private const FEED    = ['network' => Protocol::FEED];
	private const PERSON  = ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_PERSON];
	private const GROUP   = ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_COMMUNITY];
	private const CHANNEL = ['network' => Protocol::ACTIVITYPUB, 'account-type' => Contact::TYPE_COMMUNITY, 'media-type' => Item::PT_VIDEO];

	public static function dataCheckProbed(): array
	{
		return [
			'feed'                     => [FollowTarget::Feed, self::FEED, ''],
			'group'                    => [FollowTarget::Group, self::GROUP, ''],
			'video channel'            => [FollowTarget::Video, self::CHANNEL, ''],
			'person instead of feed'   => [FollowTarget::Feed, self::PERSON, 'This address doesn\'t belong to a feed, but to an account on ActivityPub.'],
			'group instead of feed'    => [FollowTarget::Feed, self::GROUP, 'This address belongs to a group.'],
			'person instead of group'  => [FollowTarget::Group, self::PERSON, 'This address doesn\'t belong to a group, but to an account on ActivityPub.'],
			'channel instead of group' => [FollowTarget::Group, self::CHANNEL, 'This address belongs to a video channel or a video feed.'],
			'person instead of video'  => [FollowTarget::Video, self::PERSON, 'This address doesn\'t belong to a video channel, but to an account on ActivityPub.'],
			'feed instead of video'    => [FollowTarget::Video, self::FEED, 'This address belongs to a feed.'],
			'no feed found'            => [FollowTarget::Feed, ['network' => Protocol::PHANTOM], 'No feed was found at this address.'],
			'no group found'           => [FollowTarget::Group, ['network' => Protocol::PHANTOM], 'No group was found at this address.'],
			'no video channel found'   => [FollowTarget::Video, [], 'No video channel was found at this address.'],
		];
	}

	#[DataProvider('dataCheckProbed')]
	public function testCheckProbed(FollowTarget $target, array $probed, string $expected): void
	{
		// The messages are compared untranslated, since they can differ in the English translations
		$l10n = $this->createStub(L10n::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, ...$vars): string => vsprintf($text, $vars));

		$message = (new FollowTargetCheck($l10n))->checkProbed($probed, $target);

		if ($expected === '') {
			self::assertSame('', $message);
		} else {
			self::assertStringStartsWith($expected, $message);
		}
	}
}
