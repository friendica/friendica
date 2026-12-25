<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Database;

use Friendica\Delivery\Maintenance\PostUpdate;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Test\FixtureTestCase;
use ReflectionMethod;

class PostUpdateMediaTypeTest extends FixtureTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		$this->loadFixture(__DIR__ . '/../../Fixtures/media-type/fixture.php', DI::dba());

		DI::keyValue()->set('post_update_version', 1607);
		DI::keyValue()->delete('post_update_version_1612_id');
	}

	private function getMediaType(int $id): int
	{
		return (int) DI::dba()->selectFirst('contact', ['media-type'], ['id' => $id])['media-type'];
	}

	public function testAccountsOnVideoPlatformsGetTheVideoMediaType(): void
	{
		$done = (new ReflectionMethod(PostUpdate::class, 'update1612'))->invoke(null);

		self::assertTrue($done);
		self::assertSame(Item::PT_VIDEO, $this->getMediaType(3915));
		self::assertSame(Item::PT_ARTICLE, $this->getMediaType(3917));
		self::assertSame(Item::PT_ARTICLE, $this->getMediaType(3911));
		self::assertSame(1612, (int) DI::keyValue()->get('post_update_version'));
	}

	public function testFeedsKeepTheirMediaType(): void
	{
		(new ReflectionMethod(PostUpdate::class, 'update1612'))->invoke(null);

		self::assertSame(Item::PT_ARTICLE, $this->getMediaType(3901));
		self::assertSame(Item::PT_AUDIO, $this->getMediaType(3903));
		self::assertSame(Item::PT_DOCUMENT, $this->getMediaType(3907));
	}
}
