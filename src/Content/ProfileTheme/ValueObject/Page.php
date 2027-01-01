<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The displayed page of a blog.
 *
 * On a permalink page "previous" and "next" are the addresses of the newer and the older post.
 */
final readonly class Page
{
	/**
	 * @param string                                $type        "index", "tag", "day" or "permalink"
	 * @param list<array{number: int, url: string}> $jumps       Pages that are directly linked
	 * @param bool                                  $isIndexable False when search engines must not index the page because of an author
	 */
	public function __construct(
		public string $type,
		public int $number,
		public int $total,
		public string $previous,
		public string $next,
		public array $jumps = [],
		public string $tag = '',
		public ?Day $day = null,
		public bool $isIndexable = true,
	) {}
}
