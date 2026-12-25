<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * Rendering of the content of posts
 *
 * @internal Proof of concept, no BC promise yet
 */
interface ContentItem
{
	/**
	 * @param array<string, mixed> $item
	 */
	public function addSharedPost(array $item, string $body = ''): string;
}
