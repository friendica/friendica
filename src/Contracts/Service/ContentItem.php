<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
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
	 * Returns the body of the post with the block of the shared post, or the unchanged body if it shares none
	 *
	 * The post is handed over as the array of its fields, a value object is still missing. "uri-id", "uid",
	 * "quote-uri-id" and "body" are read.
	 *
	 * @param array<string, mixed> $item the fields of the post
	 */
	public function addSharedPost(array $item): string;
}
