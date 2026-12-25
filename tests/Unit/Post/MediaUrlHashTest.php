<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Post;

use Friendica\Domain\Post\MediaUrlHash;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\TestCase;

final class MediaUrlHashTest extends TestCase
{
	private const PHOTO_URL    = 'https://friendica.example/photo/media/320/42';
	private const RESOURCE_URL = 'https://remote.example/image.jpg';

	private static function hashOf(string $url): string
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

		return (string) $query[MediaUrlHash::QUERY_PARAMETER];
	}

	public function testAppendedHashIsValidForTheResource(): void
	{
		$url = MediaUrlHash::append(self::PHOTO_URL, self::RESOURCE_URL);

		self::assertStringStartsWith(self::PHOTO_URL . '?' . MediaUrlHash::QUERY_PARAMETER . '=', $url);
		self::assertTrue(MediaUrlHash::isValid(self::RESOURCE_URL, self::hashOf($url)));
	}

	public function testHashIsInvalidForAnotherResource(): void
	{
		$hash = self::hashOf(MediaUrlHash::append(self::PHOTO_URL, self::RESOURCE_URL));

		self::assertFalse(MediaUrlHash::isValid('https://remote.example/other.jpg', $hash));
	}

	public function testEmptyOrWrongHashIsInvalid(): void
	{
		self::assertFalse(MediaUrlHash::isValid(self::RESOURCE_URL, ''));
		self::assertFalse(MediaUrlHash::isValid(self::RESOURCE_URL, str_repeat('0', 32)));
	}

	public function testExistingQueryIsKept(): void
	{
		$url = MediaUrlHash::append(self::PHOTO_URL . '?blur=1', self::RESOURCE_URL);

		self::assertStringStartsWith(self::PHOTO_URL . '?blur=1&' . MediaUrlHash::QUERY_PARAMETER . '=', $url);
	}

	public function testStoredUrlMatchesTheUriOfAnEntity(): void
	{
		$stored = 'https://remote.example/some image.jpg';
		$hash   = self::hashOf(MediaUrlHash::append(self::PHOTO_URL, (string) new Uri($stored)));

		self::assertTrue(MediaUrlHash::isValid($stored, $hash));
	}

	public function testMalformedUrlIsHashedAsItIs(): void
	{
		$malformed = 'http:///image.jpg';
		$hash      = self::hashOf(MediaUrlHash::append(self::PHOTO_URL, $malformed));

		self::assertTrue(MediaUrlHash::isValid($malformed, $hash));
		self::assertFalse(MediaUrlHash::isValid(self::RESOURCE_URL, $hash));
	}
}
