<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The HTML of a page that is rendered with a theme.
 */
final readonly class RenderedPage
{
	/**
	 * @param bool $isIndexable False when search engines must not index the page
	 */
	public function __construct(
		public string $html,
		public bool $isIndexable,
	) {}
}
