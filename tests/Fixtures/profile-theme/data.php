<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

$image = fn (string $color, int $width, int $height): string => 'data:image/svg+xml,' . rawurlencode(
	'<svg xmlns="http://www.w3.org/2000/svg" width="' . $width . '" height="' . $height . '"><rect width="100%" height="100%" fill="' . $color . '"/></svg>',
);

$post = fn (int $id, string $type, string $created, array $fields): array => array_merge([
	'type'          => $type,
	'id'            => $id,
	'url'           => 'https://friendica.local/~jane/post/' . $id,
	'created'       => new DateTimeImmutable($created, new DateTimeZone('UTC')),
	'relative_date' => '2 days ago',
	'date_names'    => ['day' => 'Montag', 'short_day' => 'Mo', 'month' => 'Dezember', 'short_month' => 'Dez', 'suffix' => ''],
	'title'         => '',
	'body'          => '',
	'source'        => '',
	'embed'         => '',
	'media'         => ['url' => 'https://friendica.local/media.ogg', 'preview' => '', 'name' => 'Song', 'author' => ''],
	'photos'        => [],
	'link'          => null,
	'reshare'       => null,
	'tags'          => [],
	'reactions'     => 0,
	'buttons'       => ['url' => 'https://friendica.local/display/' . $id, 'like' => 'Like', 'reshare' => 'Reshare'],
	'notes'         => '',
], $fields);

return [
	'blog' => [
		'name'        => 'jane',
		'title'       => 'Jane & the garden',
		'description' => '<p>Notes about <em>plants</em> and code</p>',
		'url'         => 'https://friendica.local/~jane',
		'feed'        => 'https://friendica.local/feed/jane/',
		'favicon'     => 'https://friendica.local/favicon.ico',
		'avatar'      => $image('seagreen', 96, 96),
		'header'      => '',
		'pages'       => [
			['label' => 'About', 'url' => 'https://friendica.local/~jane/about'],
			['label' => 'Contact', 'url' => 'https://friendica.local/~jane/contact'],
		],
		'years'    => '2020-2026',
		'language' => 'German',
		'followed' => [['name' => 'joe', 'title' => 'Joe Doe', 'url' => 'https://remote.test/joe', 'avatar' => 'https://friendica.local/photo/contact/80/7']],
	],
	'page' => [
		'type'     => 'index',
		'number'   => 1,
		'total'    => 3,
		'previous' => '',
		'next'     => 'https://friendica.local/~jane?page=2',
		'jumps'    => array_map(fn (int $number): array => ['number' => $number, 'url' => 'https://friendica.local/~jane?page=' . $number], range(1, 3)),
		'tag'      => '',
		'day'      => null,
	],
	'posts' => [
		$post(7, 'text', '2026-12-28 18:05:09', [
			'title' => 'Winter <break>',
			'body'  => '<p>The beds are covered. A tag like {Title} in a post stays as it is.</p>',
			'tags'  => [
				['name' => 'garden', 'url' => 'https://friendica.local/~jane/tagged/garden'],
				['name' => 'New Year', 'url' => 'https://friendica.local/~jane/tagged/New%20Year'],
			],
			'reactions' => 3,
			'notes'     => '<ol class="notes"><li class="note">Joe: Enjoy the break!</li></ol>',
		]),
		$post(6, 'photo', '2026-12-28 09:00:00', [
			'body'      => '<p>First snow</p>',
			'photos'    => [['url' => $image('lightsteelblue', 1000, 600), 'width' => 1000, 'height' => 600, 'alt' => 'Snow on the "shed"']],
			'reactions' => 1,
		]),
		$post(5, 'photoset', '2026-12-26 12:00:00', [
			'body'   => '<p>Colours of the year</p>',
			'photos' => [
				['url' => $image('tomato', 400, 200), 'width' => 400, 'height' => 200, 'alt' => 'Tomatoes'],
				['url' => $image('gold', 400, 200), 'width' => 400, 'height' => 200, 'alt' => ''],
			],
		]),
		$post(4, 'quote', '2026-12-25 12:00:00', [
			'body'   => 'To plant a garden is to believe in tomorrow.',
			'source' => '<a href="https://example.com/quotes">Unknown</a>',
		]),
		$post(3, 'link', '2026-12-24 12:00:00', [
			'body'    => '<p>Worth reading</p>',
			'link'    => ['url' => 'https://www.example.com/seeds?a=1&b=2', 'name' => 'Saving seeds', 'description' => '', 'image' => '', 'author' => ''],
			'reshare' => ['name' => 'joe', 'title' => 'Joe', 'url' => 'https://friendica.local/profile/joe', 'avatar' => $image('orchid', 48, 48), 'post' => 'https://friendica.local/display/9'],
		]),
		$post(2, 'video', '2026-12-23 12:00:00', [
			'body'  => '<p>Bees</p>',
			'embed' => '<video controls src="https://friendica.local/bees.mp4" style="width: 100%"></video>',
		]),
		$post(1, 'audio', '2026-12-22 12:00:00', [
			'embed' => '<audio controls src="https://friendica.local/birds.ogg"></audio>',
		]),
	],
];
