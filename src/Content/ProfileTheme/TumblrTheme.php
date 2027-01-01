<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme;

/**
 * A parsed Tumblr theme.
 *
 * Text nodes are plain strings, all other nodes are arrays with a "type".
 *
 * @phpstan-type Node   string|array{type: string, name: string, prefix?: string, text?: string, length?: int, nodes?: array}
 * @phpstan-type Option array{type: string, name: string, default: string, choices: array<string, string>}
 */
final readonly class TumblrTheme
{
	/**
	 * @param list<Node>            $nodes
	 * @param array<string, Option> $options The options the theme offers, the key is "type:name" in lower case
	 */
	public function __construct(
		public array $nodes,
		public array $options,
	) {}
}
