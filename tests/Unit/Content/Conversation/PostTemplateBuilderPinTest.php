<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Conversation;

use Friendica\App;
use Friendica\App\BaseURL;
use Friendica\Content\Conversation\PostTemplateBuilder;
use Friendica\Content\Item as ContentItem;
use Friendica\Content\Conversation\ActivityFormatter;
use Friendica\Core\Addon\AddonHelper;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Model\Item as ItemModel;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;

/**
 * The "Pin" / "Unpin" entry of the post menu.
 *
 * Regression target: the entry vanished from the post menu when the post templates were unified.
 */
class PostTemplateBuilderPinTest extends TestCase
{
	private const UID = 7;

	private function builder(int $uid): PostTemplateBuilder
	{
		$l10n = $this->createMock(L10n::class);
		$l10n->method('t')->willReturnArgument(0);
		$config = $this->createMock(IManageConfigValues::class);

		return new PostTemplateBuilder(
			$l10n,
			$config,
			$this->createMock(App\Arguments::class),
			$this->createMock(BaseURL::class),
			$this->createMock(IManagePersonalConfigValues::class),
			$this->createMock(EventDispatcherInterface::class),
			$this->createMock(AddonHelper::class),
			new NullLogger(),
			$this->createMock(ContentItem::class),
			new ActivityFormatter($l10n, $config),
			$uid,
		);
	}

	private function item(array $override = []): array
	{
		return $override + ['uid' => self::UID, 'origin' => true, 'private' => ItemModel::PUBLIC, 'featured' => false];
	}

	public function testOwnPublicPostOffersPin(): void
	{
		$pin = $this->builder(self::UID)->buildPinData($this->item(), self::UID);

		self::assertIsArray($pin);
		self::assertSame('Pin', $pin['do']);
		self::assertSame('Unpin', $pin['undo']);
		self::assertSame('', $pin['classdo']);
		self::assertSame('hidden', $pin['classundo']);
	}

	public function testPinnedPostOffersUnpin(): void
	{
		$pin = $this->builder(self::UID)->buildPinData($this->item(['featured' => true]), self::UID);

		self::assertIsArray($pin);
		self::assertSame('hidden', $pin['classdo']);
		self::assertSame('', $pin['classundo']);
	}

	public function testUnlistedPostOffersPin(): void
	{
		self::assertIsArray($this->builder(self::UID)->buildPinData($this->item(['private' => ItemModel::UNLISTED]), self::UID));
	}

	public function testNoPinForPrivatePost(): void
	{
		self::assertFalse($this->builder(self::UID)->buildPinData($this->item(['private' => ItemModel::PRIVATE]), self::UID));
	}

	public function testNoPinOnSomeoneElsesProfile(): void
	{
		self::assertFalse($this->builder(self::UID)->buildPinData($this->item(), self::UID + 1));
	}

	public function testNoPinForVisitors(): void
	{
		self::assertFalse($this->builder(0)->buildPinData($this->item(), 0));
	}

	public function testNoPinForPostsOfOtherNodes(): void
	{
		self::assertFalse($this->builder(self::UID)->buildPinData($this->item(['origin' => false]), self::UID));
	}

	public function testNoPinForPublicCopies(): void
	{
		self::assertFalse($this->builder(self::UID)->buildPinData($this->item(['uid' => 0]), self::UID));
	}
}
