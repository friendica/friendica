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
			$this->createStub(App\Arguments::class),
			$this->createStub(BaseURL::class),
			$this->createStub(IManagePersonalConfigValues::class),
			$this->createStub(EventDispatcherInterface::class),
			$this->createStub(AddonHelper::class),
			new NullLogger(),
			$this->createStub(ContentItem::class),
			new ActivityFormatter($l10n, $config),
			$uid,
		);
	}

	/**
	 * @return array<string, mixed>|false
	 */
	private function pin(array $item, int $profileOwner, int $uid = self::UID): array|false
	{
		return (new \ReflectionMethod(PostTemplateBuilder::class, 'buildPinData'))
			->invoke($this->builder($uid), $item, $profileOwner);
	}

	private function item(array $override = []): array
	{
		return $override + ['uid' => self::UID, 'origin' => true, 'private' => ItemModel::PUBLIC, 'featured' => false, 'gravity' => ItemModel::GRAVITY_PARENT];
	}

	public function testOwnPublicPostOffersPin(): void
	{
		$pin = $this->pin($this->item(), self::UID);

		self::assertIsArray($pin);
		self::assertSame('Pin to your wall', $pin['do']);
		self::assertSame('Unpin from your wall', $pin['undo']);
		self::assertSame('', $pin['classdo']);
		self::assertSame('hidden', $pin['classundo']);
	}

	public function testPinnedPostOffersUnpin(): void
	{
		$pin = $this->pin($this->item(['featured' => true]), self::UID);

		self::assertIsArray($pin);
		self::assertSame('hidden', $pin['classdo']);
		self::assertSame('', $pin['classundo']);
	}

	public function testUnlistedPostOffersPin(): void
	{
		self::assertIsArray($this->pin($this->item(['private' => ItemModel::UNLISTED]), self::UID));
	}

	public function testNoPinForPrivatePost(): void
	{
		self::assertFalse($this->pin($this->item(['private' => ItemModel::PRIVATE]), self::UID));
	}

	public function testNoPinOnSomeoneElsesProfile(): void
	{
		self::assertFalse($this->pin($this->item(), self::UID + 1));
	}

	public function testNoPinForVisitors(): void
	{
		self::assertFalse($this->pin($this->item(), 0, 0));
	}

	public function testNoPinForPostsOfOtherNodes(): void
	{
		self::assertFalse($this->pin($this->item(['origin' => false]), self::UID));
	}

	public function testNoPinForNonParentGravities(): void
	{
		foreach ([ItemModel::GRAVITY_ACTIVITY, ItemModel::GRAVITY_COMMENT, ItemModel::GRAVITY_UNKNOWN] as $gravity) {
			self::assertFalse($this->pin($this->item(['gravity' => $gravity]), self::UID), 'gravity ' . $gravity);
		}
	}

	public function testNoPinForPublicCopies(): void
	{
		self::assertFalse($this->pin($this->item(['uid' => 0]), self::UID));
	}
}
