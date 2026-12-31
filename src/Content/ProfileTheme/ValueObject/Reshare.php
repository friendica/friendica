<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The origin of a reshared post.
 */
final readonly class Reshare
{
	/**
	 * @param string $url Address of the reshared post
	 */
	public function __construct(
		public Person $author,
		public string $url,
	) {}
}
