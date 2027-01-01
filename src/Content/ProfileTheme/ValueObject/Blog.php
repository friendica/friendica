<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\ValueObject;

/**
 * The owner of a blog and the general data of the blog.
 */
final readonly class Blog
{
	/**
	 * @param string                                  $description Sanitized HTML
	 * @param string                                  $language    Language code, for example "de" or "pt-br"
	 * @param list<array{label: string, url: string}> $pages
	 * @param list<Person>                            $followed
	 */
	public function __construct(
		public string $name,
		public string $title,
		public string $description,
		public string $url,
		public string $feed,
		public string $favicon,
		public string $avatar,
		public string $header,
		public string $years,
		public string $language,
		public array $pages = [],
		public array $followed = [],
	) {}
}
