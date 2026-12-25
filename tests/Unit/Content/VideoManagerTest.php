<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content;

use Friendica\Delivery\Content\VideoManager;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class VideoManagerTest extends TestCase
{
	public static function dataIsChannel(): array
	{
		return [
			'video channel' => [Protocol::ACTIVITYPUB, Contact::TYPE_COMMUNITY, Item::PT_VIDEO, true],
			'video account' => [Protocol::ACTIVITYPUB, Contact::TYPE_PERSON, Item::PT_VIDEO, false],
			'group'         => [Protocol::ACTIVITYPUB, Contact::TYPE_COMMUNITY, Item::PT_ARTICLE, false],
			'video feed'    => [Protocol::FEED, Contact::TYPE_NEWS, Item::PT_VIDEO, true],
			'YouTube feed'  => [Protocol::FEED, Contact::TYPE_NEWS, Item::PT_DOCUMENT, true],
			'audio podcast' => [Protocol::FEED, Contact::TYPE_NEWS, Item::PT_AUDIO, false],
			'news feed'     => [Protocol::FEED, Contact::TYPE_NEWS, Item::PT_ARTICLE, false],
		];
	}

	#[DataProvider('dataIsChannel')]
	public function testIsChannel(string $network, int $contactType, int $mediaType, bool $expected): void
	{
		$manager = (new ReflectionClass(VideoManager::class))->newInstanceWithoutConstructor();

		self::assertSame($expected, $manager->isChannel(['network' => $network, 'contact-type' => $contactType, 'media-type' => $mediaType]));
	}
}
