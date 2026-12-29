<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Factory\Api\Friendica;

use Friendica\DI;
use Friendica\Factory\Api\Friendica\Activities;
use Friendica\Test\FixtureTestCase;

class ActivitiesTest extends FixtureTestCase
{
	private const URI_ID     = 1;
	private const PUBLIC_UID = 0;

	public function testCreateFromUriId(): void
	{
		$result = (new Activities(DI::logger(), DI::twitterUser()))
			->createFromUriId(self::URI_ID, self::PUBLIC_UID);

		self::assertArrayHasKey('like', $result);
		self::assertArrayHasKey('dislike', $result);
		self::assertArrayHasKey('attendyes', $result);
		self::assertArrayHasKey('attendno', $result);
		self::assertArrayHasKey('attendmaybe', $result);
	}

	public function testCreateFromUriIdAsXml(): void
	{
		$result = (new Activities(DI::logger(), DI::twitterUser()))
			->createFromUriId(self::URI_ID, self::PUBLIC_UID, 'xml');

		self::assertArrayHasKey('friendica:like', $result);
		self::assertArrayHasKey('friendica:dislike', $result);
		self::assertArrayHasKey('friendica:attendyes', $result);
		self::assertArrayHasKey('friendica:attendno', $result);
		self::assertArrayHasKey('friendica:attendmaybe', $result);
	}
}
