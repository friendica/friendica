<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The day that is displayed on a page.
 */
final readonly class Day
{
	/**
	 * @param string $previous Address of the previous day with posts, empty if there is none
	 * @param string $next     Address of the next day with posts, empty if there is none
	 */
	public function __construct(
		public \DateTimeInterface $date,
		public DateNames $names,
		public string $previous,
		public string $next,
	) {}
}
