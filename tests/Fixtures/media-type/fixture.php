<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

use Friendica\Core\Protocol;
use Friendica\Model\Contact;
use Friendica\Model\Item;

/**
 * Feeds and channels with different media types for the user 1042 of the API fixture.
 *
 * Every subscribed contact consists of a user contact (even id) and a public contact (odd id) with the same uri-id.
 */
$contact = fn (int $id, int $uid, int $uriId, string $url, string $network, int $contactType, int $mediaType, ?int $gsid = null): array => [
	'id'           => $id,
	'uid'          => $uid,
	'uri-id'       => $uriId,
	'name'         => basename($url),
	'nick'         => basename($url),
	'self'         => 0,
	'url'          => $url,
	'nurl'         => str_replace('https://', 'http://', $url),
	'poll'         => $url,
	'network'      => $network,
	'contact-type' => $contactType,
	'media-type'   => $mediaType,
	'gsid'         => $gsid,
	'rel'          => $uid ? Contact::SHARING : Contact::NOTHING,
	'pending'      => 0,
	'blocked'      => 0,
	'archive'      => 0,
];

return [
	'gserver' => [
		[
			'id'       => 1900,
			'url'      => 'https://video.example',
			'nurl'     => 'http://video.example',
			'platform' => 'peertube',
			'network'  => Protocol::ACTIVITYPUB,
		],
		[
			'id'       => 1901,
			'url'      => 'https://social.example',
			'nurl'     => 'http://social.example',
			'platform' => 'mastodon',
			'network'  => Protocol::ACTIVITYPUB,
		],
	],
	'item-uri' => [
		['id' => 20900, 'uri' => 'https://news.example/feed.xml', 'guid' => 'media-type-20900'],
		['id' => 20901, 'uri' => 'https://audio.example/podcast.xml', 'guid' => 'media-type-20901'],
		['id' => 20902, 'uri' => 'https://videopodcast.example/podcast.xml', 'guid' => 'media-type-20902'],
		['id' => 20903, 'uri' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UC0123456789', 'guid' => 'media-type-20903'],
		['id' => 20904, 'uri' => 'https://video.example/video-channels/subscribed', 'guid' => 'media-type-20904'],
		['id' => 20905, 'uri' => 'https://social.example/groups/subscribed', 'guid' => 'media-type-20905'],
		['id' => 20906, 'uri' => 'https://video.example/video-channels/public', 'guid' => 'media-type-20906'],
		['id' => 20907, 'uri' => 'https://video.example/accounts/undetected', 'guid' => 'media-type-20907'],
		['id' => 20930, 'uri' => 'mailto:list@lists.example', 'guid' => 'media-type-20930'],
		['id' => 20931, 'uri' => 'mailto:alice@mail.example', 'guid' => 'media-type-20931'],
		['id' => 20908, 'uri' => 'https://social.example/users/undetected', 'guid' => 'media-type-20908'],
	],
	'contact' => [
		// A mailing list and a person that the user is connected with via mail
		$contact(3920, 1042, 20930, 'mailto:list@lists.example', Protocol::MAIL, Contact::TYPE_COMMUNITY, Item::PT_ARTICLE),
		$contact(3921, 0, 20930, 'mailto:list@lists.example', Protocol::MAIL, Contact::TYPE_COMMUNITY, Item::PT_ARTICLE),
		$contact(3922, 1042, 20931, 'mailto:alice@mail.example', Protocol::MAIL, Contact::TYPE_PERSON, Item::PT_ARTICLE),
		$contact(3923, 0, 20931, 'mailto:alice@mail.example', Protocol::MAIL, Contact::TYPE_PERSON, Item::PT_ARTICLE),
		$contact(3900, 1042, 20900, 'https://news.example/feed.xml', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_ARTICLE),
		$contact(3901, 0, 20900, 'https://news.example/feed.xml', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_ARTICLE),
		$contact(3902, 1042, 20901, 'https://audio.example/podcast.xml', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_AUDIO),
		$contact(3903, 0, 20901, 'https://audio.example/podcast.xml', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_AUDIO),
		$contact(3904, 1042, 20902, 'https://videopodcast.example/podcast.xml', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_VIDEO),
		$contact(3905, 0, 20902, 'https://videopodcast.example/podcast.xml', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_VIDEO),
		$contact(3906, 1042, 20903, 'https://www.youtube.com/feeds/videos.xml?channel_id=UC0123456789', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_DOCUMENT),
		$contact(3907, 0, 20903, 'https://www.youtube.com/feeds/videos.xml?channel_id=UC0123456789', Protocol::FEED, Contact::TYPE_NEWS, Item::PT_DOCUMENT),
		$contact(3908, 1042, 20904, 'https://video.example/video-channels/subscribed', Protocol::ACTIVITYPUB, Contact::TYPE_COMMUNITY, Item::PT_VIDEO, 1900),
		$contact(3909, 0, 20904, 'https://video.example/video-channels/subscribed', Protocol::ACTIVITYPUB, Contact::TYPE_COMMUNITY, Item::PT_VIDEO, 1900),
		$contact(3910, 1042, 20905, 'https://social.example/groups/subscribed', Protocol::ACTIVITYPUB, Contact::TYPE_COMMUNITY, Item::PT_ARTICLE, 1901),
		$contact(3911, 0, 20905, 'https://social.example/groups/subscribed', Protocol::ACTIVITYPUB, Contact::TYPE_COMMUNITY, Item::PT_ARTICLE, 1901),
		// Public contacts without a subscription
		$contact(3913, 0, 20906, 'https://video.example/video-channels/public', Protocol::ACTIVITYPUB, Contact::TYPE_COMMUNITY, Item::PT_VIDEO, 1900),
		// Accounts whose media type hasn't been detected yet, used by the post update
		$contact(3915, 0, 20907, 'https://video.example/accounts/undetected', Protocol::ACTIVITYPUB, Contact::TYPE_PERSON, Item::PT_ARTICLE, 1900),
		$contact(3917, 0, 20908, 'https://social.example/users/undetected', Protocol::ACTIVITYPUB, Contact::TYPE_PERSON, Item::PT_ARTICLE, 1901),
	],
];
