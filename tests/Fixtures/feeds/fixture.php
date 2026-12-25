<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Post\Item;

/**
 * Posts of the news feed (public contact 3901) and of the audio podcast (public contact 3903) of the media type fixture
 * for the user 1042 of the API fixture. The media type fixture has to be loaded first.
 *
 * - 20910: news feed, unseen
 * - 20911: news feed, unseen, newest post of the feed, but not visible
 * - 20912: podcast, seen
 * - 20913: podcast, unseen, newest post of the feed
 */
$post = fn (int $postUserId, int $uriId, int $owner, int $contactId, string $created, bool $unseen, bool $visible): array => [
	'item-uri' => [
		'id'   => $uriId,
		'uri'  => 'https://feeds.example/entry/' . $uriId,
		'guid' => 'feeds-' . $uriId,
	],
	'post-content' => [
		'uri-id' => $uriId,
		'title'  => 'Entry ' . $uriId,
		'body'   => 'Text of the entry ' . $uriId,
		'plink'  => 'https://feeds.example/entry/' . $uriId,
	],
	'post' => [
		'uri-id'        => $uriId,
		'parent-uri-id' => $uriId,
		'thr-parent-id' => $uriId,
		'created'       => $created,
		'received'      => $created,
		'gravity'       => Item::GRAVITY_PARENT,
		'network'       => Protocol::FEED,
		'owner-id'      => $owner,
		'author-id'     => $owner,
		'causer-id'     => $owner,
		'vid'           => 408,
		'private'       => Item::PUBLIC,
		'global'        => false,
		'visible'       => $visible,
		'deleted'       => 0,
	],
	'post-user' => [
		'id'            => $postUserId,
		'uri-id'        => $uriId,
		'parent-uri-id' => $uriId,
		'thr-parent-id' => $uriId,
		'created'       => $created,
		'received'      => $created,
		'gravity'       => Item::GRAVITY_PARENT,
		'network'       => Protocol::FEED,
		'owner-id'      => $owner,
		'author-id'     => $owner,
		'causer-id'     => $owner,
		'vid'           => 408,
		'private'       => Item::PUBLIC,
		'global'        => false,
		'visible'       => $visible,
		'deleted'       => 0,
		'uid'           => 1042,
		'contact-id'    => $contactId,
		'unseen'        => $unseen,
		'hidden'        => 0,
	],
	'post-thread' => [
		'uri-id'    => $uriId,
		'owner-id'  => $owner,
		'author-id' => $owner,
		'causer-id' => $owner,
		'network'   => Protocol::FEED,
		'created'   => $created,
		'received'  => $created,
		'commented' => $created,
	],
	'post-thread-user' => [
		'uri-id'       => $uriId,
		'uid'          => 1042,
		'post-user-id' => $postUserId,
		'owner-id'     => $owner,
		'author-id'    => $owner,
		'causer-id'    => $owner,
		'contact-id'   => $contactId,
		'network'      => Protocol::FEED,
		'created'      => $created,
		'received'     => $created,
		'commented'    => $created,
		'unseen'       => $unseen,
	],
];

$posts = [
	$post(1591, 20910, 3901, 3900, '2026-12-01 10:00:00', true, true),
	$post(1592, 20911, 3901, 3900, '2026-12-03 10:00:00', true, false),
	$post(1593, 20912, 3903, 3902, '2026-12-02 10:00:00', false, true),
	$post(1594, 20913, 3903, 3902, '2026-12-04 10:00:00', true, true),
];

$rows = [];
foreach ($posts as $tables) {
	foreach ($tables as $table => $row) {
		$rows[$table][] = $row;
	}
}

return $rows;
