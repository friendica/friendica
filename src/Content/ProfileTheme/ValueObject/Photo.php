<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * A photo of a post, the size is 0 when it isn't known.
 */
final readonly class Photo
{
	public function __construct(
		public string $url,
		public int $width,
		public int $height,
		public string $alt,
	) {}
}
