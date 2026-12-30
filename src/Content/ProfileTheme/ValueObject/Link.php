<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * A link to a page or a file that is attached to a post.
 */
final readonly class Link
{
	public function __construct(
		public string $url,
		public string $name = '',
		public string $description = '',
		public string $image = '',
		public string $author = '',
	) {}
}
