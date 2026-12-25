<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content;

use Friendica\Delivery\Content\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeatureTest extends TestCase
{
	/** @return array<string, array{array, string[]}> */
	public static function widgetOrders(): array
	{
		return [
			'nothing stored' => [
				[],
				Feature::NETWORK_WIDGETS,
			],
			'complete order' => [
				array_reverse(Feature::NETWORK_WIDGETS),
				array_reverse(Feature::NETWORK_WIDGETS),
			],
			'stored before the deck existed' => [
				[Feature::FOLDERS, Feature::CIRCLES, Feature::GROUPS, Feature::PAGES, Feature::ARCHIVE, Feature::NETWORKS, Feature::ACCOUNTS, Feature::CHANNELS, Feature::SEARCHES, Feature::NOSHARER, Feature::TRENDING_TAGS],
				[Feature::FOLDERS, Feature::CIRCLES, Feature::GROUPS, Feature::PAGES, Feature::ARCHIVE, Feature::NETWORKS, Feature::ACCOUNTS, Feature::CHANNELS, Feature::SEARCHES, Feature::NOSHARER, Feature::TRENDING_TAGS, Feature::DECK],
			],
			'partial order' => [
				[Feature::DECK, Feature::SEARCHES],
				[Feature::DECK, Feature::SEARCHES, Feature::CIRCLES, Feature::GROUPS, Feature::PAGES, Feature::ARCHIVE, Feature::NETWORKS, Feature::ACCOUNTS, Feature::CHANNELS, Feature::FOLDERS, Feature::NOSHARER, Feature::TRENDING_TAGS],
			],
			'removed widget and duplicates' => [
				['removed', Feature::DECK, Feature::DECK, Feature::CIRCLES],
				[Feature::DECK, Feature::CIRCLES, Feature::GROUPS, Feature::PAGES, Feature::ARCHIVE, Feature::NETWORKS, Feature::ACCOUNTS, Feature::CHANNELS, Feature::SEARCHES, Feature::FOLDERS, Feature::NOSHARER, Feature::TRENDING_TAGS],
			],
		];
	}

	#[DataProvider('widgetOrders')]
	public function testSortWidgets(array $order, array $expected): void
	{
		self::assertSame($expected, Feature::sortWidgets($order, Feature::NETWORK_WIDGETS));
	}

	public function testSortWidgetsKeepsWidgetsOfAddons(): void
	{
		// The settings page passes the widgets from Feature::get(), which addons can extend
		self::assertSame(
			[Feature::DECK, 'addon', Feature::CIRCLES],
			Feature::sortWidgets([Feature::DECK, 'addon'], [Feature::CIRCLES, Feature::DECK, 'addon']),
		);
	}

	public function testSortWidgetsDropsWidgetsThatAreNotOffered(): void
	{
		// Locked features are missing in the list of the settings page
		self::assertSame([Feature::CIRCLES], Feature::sortWidgets([Feature::DECK, Feature::CIRCLES], [Feature::CIRCLES]));
	}

	public function testDeckIsTheLastNetworkWidget(): void
	{
		self::assertSame(Feature::DECK, Feature::NETWORK_WIDGETS[array_key_last(Feature::NETWORK_WIDGETS)]);
	}
}
