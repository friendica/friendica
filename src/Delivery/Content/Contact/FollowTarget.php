<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Contact;

use Friendica\Domain\Contact\Repository\ContactByType;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Contact;

/**
 * Kind of contact that a page lets the user follow, like the feed overview only lets the user subscribe to feeds
 */
enum FollowTarget: string
{
	case Feed  = 'feed';
	case Group = 'group';
	case Video = 'video';

	/**
	 * Network that the contact is followed with, empty when the network is detected
	 */
	public function getNetwork(): string
	{
		return match ($this) {
			self::Feed => Protocol::FEED,
			// Groups and video channels exist in more than one network
			self::Group, self::Video => '',
		};
	}

	/**
	 * Tests if the probed data of an address belong to this kind of contact
	 *
	 * @param array $probed Result of Probe::uri()
	 */
	public function matches(array $probed): bool
	{
		$network   = $probed['network'] ?? '';
		$videos    = in_array((int) ($probed['media-type'] ?? 0), ContactByType::VIDEO_MEDIA_TYPES, true);
		$community = (int) ($probed['account-type'] ?? 0) === Contact::TYPE_COMMUNITY;

		return match ($this) {
			// Feeds that publish videos are shown with the videos
			self::Feed => $network === Protocol::FEED && !$videos,
			// Channels on video platforms are groups as well, they are shown with the videos
			self::Group => in_array($network, [Protocol::ACTIVITYPUB, Protocol::DFRN], true) && $community && !$videos,
			// Following an account on a video platform subscribes to all of its channels, so accounts are accepted as well
			self::Video => in_array($network, [Protocol::ACTIVITYPUB, Protocol::FEED], true) && $videos,
		};
	}
}
