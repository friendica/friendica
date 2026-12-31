<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The localized names of a day and its month.
 */
final readonly class DateNames
{
	/**
	 * @param string $suffix For example "st" for the first day of the month, empty for languages that don't use it
	 */
	public function __construct(
		public string $day,
		public string $shortDay,
		public string $month,
		public string $shortMonth,
		public string $suffix,
	) {}
}
