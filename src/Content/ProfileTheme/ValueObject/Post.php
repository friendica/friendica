<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * A post of a blog.
 *
 * "body", "source", "embed" and "notes" are sanitized HTML, everything else is plain text.
 */
final readonly class Post
{
	/**
	 * @param string                                            $type      "text", "photo", "photoset", "video", "audio", "link" or "quote"
	 * @param array{url: string, like: string, reshare: string} $buttons   Address of the page to interact with the post and the labels
	 * @param list<Photo>                                       $photos
	 * @param list<array{name: string, url: string}>            $tags
	 * @param list<int>                                         $authorIds Public contacts of the author and the owner of the displayed post
	 */
	public function __construct(
		public string $type,
		public int $id,
		public string $url,
		public \DateTimeInterface $created,
		public string $relativeDate,
		public DateNames $dateNames,
		public array $buttons,
		public string $title = '',
		public string $body = '',
		public string $source = '',
		public string $embed = '',
		public ?Player $player = null,
		public array $photos = [],
		public ?Link $link = null,
		public ?Reshare $reshare = null,
		public array $tags = [],
		public int $reactions = 0,
		public string $notes = '',
		public array $authorIds = [],
	) {}
}
