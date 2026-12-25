<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Domain\Post;

use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;

/**
 * Binds the by-id photo URLs of post media and post links to the URL of the proxied resource.
 * Only someone who knows the resource URL can build a valid photo URL, so ids can't be enumerated.
 */
final class MediaUrlHash
{
	public const QUERY_PARAMETER = 'hash';

	private const HASH_ALGORITHM = 'sha256';
	private const HASH_CHARS     = 32;

	/**
	 * Appends the hash of the resource URL to the photo URL.
	 */
	public static function append(string $photoUrl, string $resourceUrl): string
	{
		$separator = str_contains($photoUrl, '?') ? '&' : '?';

		return $photoUrl . $separator . http_build_query([self::QUERY_PARAMETER => self::create($resourceUrl)]);
	}

	public static function isValid(string $resourceUrl, string $hash): bool
	{
		return $hash !== '' && hash_equals(self::create($resourceUrl), $hash);
	}

	private static function create(string $resourceUrl): string
	{
		// Entities hold the URL as Uri object, which may encode it differently than the stored string.
		try {
			$resourceUrl = (string) new Uri($resourceUrl);
		} catch (MalformedUriException) {
			// Such a URL can't be held by an entity, the stored string is used as it is
		}

		return substr(hash(self::HASH_ALGORITHM, $resourceUrl), 0, self::HASH_CHARS);
	}
}
