<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\Widget;

use Dice\Dice;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Content\Feature;
use Friendica\Delivery\Content\Widget\SidebarMenu;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\DI;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Feature::isEnabled() resolves its dependencies through the DI container,
 * so the container is filled with mocks - same approach as tests/Unit/Content/NavTest.php.
 */
class SidebarMenuTest extends TestCase
{
	private const UID = 42;

	/**
	 * @param bool     $enabled  Is the menu used instead of the widgets?
	 * @param string   $theme    Current theme
	 * @param string   $extends  Theme that the current theme is based on
	 * @param string[] $disabled Features that the user has disabled
	 */
	private function createMenu(bool $enabled, string $theme = 'frio', string $extends = '', array $disabled = []): SidebarMenu
	{
		$pConfig = $this->createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturnCallback(
			fn (int $uid, string $cat, string $key): ?bool => match (true) {
				$uid !== self::UID         => null,
				$cat === 'feature'         => !in_array($key, $disabled, true),
				$key === 'widgets_as_menu' => $enabled,
				default                    => null,
			},
		);

		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturnCallback(
			fn (string $cat, string $key, $default = null) => $cat === 'feature' ? true : $default,
		);

		// Returns the event unchanged, so the enabled state survives
		$eventDispatcher = $this->createStub(EventDispatcherInterface::class);
		$eventDispatcher->method('dispatch')->willReturnArgument(0);

		$dice = $this->createStub(Dice::class);
		$dice->method('create')->willReturnCallback(fn (string $name): object => match ($name) {
			IManageConfigValues::class         => $config,
			IManagePersonalConfigValues::class => $pConfig,
			EventDispatcherInterface::class    => $eventDispatcher,
			default                            => throw new \LogicException('Unexpected class requested: ' . $name),
		});
		DI::init($dice, true);

		$l10n = $this->createStub(L10n::class);
		$l10n->method('t')->willReturnArgument(0);

		$appHelper = $this->createStub(AppHelper::class);
		$appHelper->method('getCurrentTheme')->willReturn($theme);
		$appHelper->method('getThemeInfoValue')->willReturnCallback(fn (string $index): ?string => $index === 'extends' ? $extends : null);

		return new SidebarMenu($l10n, $pConfig, $appHelper);
	}

	/**
	 * @return string[] URLs of the menu entries
	 */
	private function getUrls(SidebarMenu $menu): array
	{
		return array_column($menu->getEntries(self::UID), 'url');
	}

	public function testIsActiveFollowsUserSetting(): void
	{
		self::assertTrue($this->createMenu(true)->isActive(self::UID));
		self::assertFalse($this->createMenu(false)->isActive(self::UID));
	}

	public function testIsNeverActiveForVisitors(): void
	{
		self::assertFalse($this->createMenu(true)->isActive(0));
	}

	/** @return array<string, array{string, bool}> */
	public static function widgets(): array
	{
		return [
			'circles'       => [Feature::CIRCLES, true],
			'groups'        => [Feature::GROUPS, true],
			'channels'      => [Feature::CHANNELS, true],
			'searches'      => [Feature::SEARCHES, true],
			'folders'       => [Feature::FOLDERS, true],
			'deck'          => [Feature::DECK, true],
			'trending tags' => [Feature::TRENDING_TAGS, true],
			'archives'      => [Feature::ARCHIVE, false],
			'networks'      => [Feature::NETWORKS, false],
		];
	}

	#[DataProvider('widgets')]
	public function testReplacesWidgetWhenActive(string $feature, bool $replaced): void
	{
		self::assertSame($replaced, $this->createMenu(true)->replaces(self::UID, $feature));
	}

	#[DataProvider('widgets')]
	public function testReplacesNothingWhenInactive(string $feature): void
	{
		self::assertFalse($this->createMenu(false)->replaces(self::UID, $feature));
	}

	public function testNoEntriesWhenInactive(): void
	{
		self::assertSame([], $this->createMenu(false)->getEntries(self::UID));
	}

	public function testDeckIsLastEntryWithFrio(): void
	{
		self::assertSame(['network', 'circles', 'channels', 'search/saved', 'folders', 'deck'], $this->getUrls($this->createMenu(true)));
	}

	public function testDeckEntryWithThemeBasedOnFrio(): void
	{
		self::assertContains('deck', $this->getUrls($this->createMenu(true, 'frio-child', 'frio')));
	}

	public function testNoDeckEntryWithOtherTheme(): void
	{
		self::assertNotContains('deck', $this->getUrls($this->createMenu(true, 'vier')));
	}

	public function testNoDeckEntryWhenDisabled(): void
	{
		self::assertNotContains('deck', $this->getUrls($this->createMenu(true, 'frio', '', [Feature::DECK])));
	}

	public function testOnlyDeckEntryIsDesktopOnly(): void
	{
		$entries = $this->createMenu(true)->getEntries(self::UID);

		self::assertSame(['deck'], array_column(array_filter($entries, fn (array $entry): bool => $entry['desktop']), 'url'));
	}

	public function testDeckEntryIsSelectable(): void
	{
		$entries = $this->createMenu(true)->getEntries(self::UID, SidebarMenu::DECK);

		self::assertSame(['deck'], array_column(array_filter($entries, fn (array $entry): bool => $entry['selected']), 'url'));
	}

	public function testHomeEntryIsAddedForTheDeckAlone(): void
	{
		$menu = $this->createMenu(true, 'frio', '', [Feature::CIRCLES, Feature::CHANNELS, Feature::SEARCHES, Feature::FOLDERS]);

		self::assertSame(['network', 'deck'], $this->getUrls($menu));
	}

	public function testNoEntriesWithoutWidgets(): void
	{
		$menu = $this->createMenu(true, 'vier', '', [Feature::CIRCLES, Feature::CHANNELS, Feature::SEARCHES, Feature::FOLDERS]);

		self::assertSame([], $menu->getEntries(self::UID));
	}
}
