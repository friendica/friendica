<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The content of posts
 *
 * @internal Proof of concept, no BC promise yet
 */
interface ContentItem
{
	/**
	 * Adds the block of the shared post
	 *
	 * @param array<string, mixed> $item the post
	 * @param string               $body text to add to instead of the body of the post
	 */
	public function addSharedPost(array $item, string $body = ''): string;
}
