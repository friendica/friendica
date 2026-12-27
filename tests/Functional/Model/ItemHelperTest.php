<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\Core\Protocol;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\ItemHelper;
use Friendica\Protocol\Activity;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class ItemHelperTest extends FixtureTestCase
{
	// Public contacts of the fixture
	private const PARENT_AUTHOR = 3043;
	private const REPLY_AUTHOR  = 3045;

	/**
	 * @return array<string, array{int, int, int}>
	 */
	public static function dataReplyVisibility(): array
	{
		return [
			'private reply to unlisted parent'  => [Item::UNLISTED, Item::PRIVATE, Item::PRIVATE],
			'public reply to unlisted parent'   => [Item::UNLISTED, Item::PUBLIC, Item::UNLISTED],
			'unlisted reply to unlisted parent' => [Item::UNLISTED, Item::UNLISTED, Item::UNLISTED],
			'private reply to public parent'    => [Item::PUBLIC, Item::PRIVATE, Item::PRIVATE],
			'public reply to public parent'     => [Item::PUBLIC, Item::PUBLIC, Item::PUBLIC],
			'public reply to private parent'    => [Item::PRIVATE, Item::PUBLIC, Item::PRIVATE],
			'unlisted reply to private parent'  => [Item::PRIVATE, Item::UNLISTED, Item::PRIVATE],
		];
	}

	#[DataProvider('dataReplyVisibility')]
	public function testReplyIsNeverMoreVisibleThanIntended(int $parentPrivate, int $replyPrivate, int $expected): void
	{
		$itemHelper = new ItemHelper(
			DI::contentItem(),
			DI::activity(),
			DI::logger(),
			DI::dba(),
			DI::postUriGenerator(),
			DI::baseUrl(),
		);

		$parent = [
			'id'        => 1,
			'uri'       => 'https://friendica.local/objects/parent',
			'uri-id'    => 20003,
			'deleted'   => 0,
			'wall'      => 0,
			'private'   => $parentPrivate,
			'author-id' => self::PARENT_AUTHOR,
			'network'   => Protocol::ACTIVITYPUB,
			'allow_cid' => '',
			'allow_gid' => '',
			'deny_cid'  => '',
			'deny_gid'  => '',
		];

		$reply = [
			'uid'       => 0,
			'origin'    => 0,
			'verb'      => Activity::POST,
			'private'   => $replyPrivate,
			'author-id' => self::REPLY_AUTHOR,
			'network'   => Protocol::ACTIVITYPUB,
			'created'   => '2026-12-22 00:00:00',
		];

		$item = $itemHelper->handleToplevelParent($reply, $parent, false);

		self::assertSame($expected, $item['private']);
	}
}
