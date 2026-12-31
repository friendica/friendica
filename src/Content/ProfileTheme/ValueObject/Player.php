<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The audio or video that is played in a post.
 */
final readonly class Player
{
	public function __construct(
		public string $url,
		public string $preview,
		public string $name,
		public string $author,
	) {}
}
