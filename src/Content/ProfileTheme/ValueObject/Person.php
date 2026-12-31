<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The owner of a blog, a followed contact or the author of a reshared post.
 */
final readonly class Person
{
	/**
	 * @param string $name  The nickname
	 * @param string $title The display name
	 */
	public function __construct(
		public string $name,
		public string $title,
		public string $url,
		public string $avatar,
	) {}
}
