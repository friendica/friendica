<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Content\Widget;

use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Content\Feature;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Delivery\Module\Deck;

/**
 * Menu that replaces the widgets for circles, channels, tags, folders and the deck.
 *
 * Apart from the deck, each entry links to an overview page instead of expanding a list of entries in the sidebar.
 */
class SidebarMenu
{
	public const HOME     = 'home';
	public const CIRCLES  = 'circles';
	public const GROUPS   = 'groups';
	public const CHANNELS = 'channels';
	public const SEARCHES = 'searches';
	public const FOLDERS  = 'folders';
	public const DECK     = 'deck';

	/**
	 * Widgets that are replaced by a menu entry, in the order of the menu
	 *
	 * The groups have no entry, since they are linked in the main navigation.
	 */
	private const WIDGETS = [
		self::CIRCLES  => Feature::CIRCLES,
		self::GROUPS   => Feature::GROUPS,
		self::CHANNELS => Feature::CHANNELS,
		self::SEARCHES => Feature::SEARCHES,
		self::FOLDERS  => Feature::FOLDERS,
		self::DECK     => Feature::DECK,
	];

	public function __construct(
		private readonly L10n $l10n,
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly AppHelper $appHelper,
	) {}

	/**
	 * Is the menu used instead of the widgets?
	 *
	 * @param int $uid
	 * @return bool
	 */
	public function isActive(int $uid): bool
	{
		return $uid && $this->pConfig->get($uid, 'system', 'widgets_as_menu', false);
	}

	/**
	 * Is the given widget (identified by its feature) replaced by an entry of the menu?
	 *
	 * @param int    $uid
	 * @param string $feature Feature name of the widget
	 * @return bool
	 */
	public function replaces(int $uid, string $feature): bool
	{
		return $this->isActive($uid) && (in_array($feature, self::WIDGETS) || $feature == Feature::TRENDING_TAGS);
	}

	/**
	 * @param int    $uid
	 * @param string $selected Key of the entry of the currently displayed overview page
	 * @return string
	 */
	public function getHTML(int $uid, string $selected = ''): string
	{
		$entries = $this->getEntries($uid, $selected);
		if (empty($entries)) {
			return '';
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('widget/sidebar_menu.tpl'), [
			'$label'   => $this->l10n->t('Sidebar menu'),
			'$entries' => $entries,
		]);
	}

	/**
	 * Entries of the menu, starting with the home page
	 *
	 * @param int    $uid
	 * @param string $selected Key of the entry of the currently displayed overview page
	 * @return array[] List of ['url', 'icon', 'label', 'selected', 'desktop'], empty when there is no menu
	 */
	public function getEntries(int $uid, string $selected = ''): array
	{
		if (!$this->isActive($uid)) {
			return [];
		}

		$entries = [
			self::CIRCLES  => ['circles',     'ri-bubble-chart-line', $this->l10n->t('Circles')],
			self::CHANNELS => ['channels',    'ri-broadcast-line',    $this->l10n->t('Channels')],
			self::SEARCHES => ['search/saved', 'ri-search-line',      $this->l10n->t('Tags')],
			self::FOLDERS  => ['folders',     'ri-folder-line',       $this->l10n->t('Folders')],
		];

		if (Deck::isAvailable($this->appHelper)) {
			$entries[self::DECK] = ['deck', 'ri-layout-column-line', $this->l10n->t('Deck')];
		}

		$menu = [];
		foreach (self::WIDGETS as $key => $feature) {
			if (!isset($entries[$key]) || !Feature::isEnabled($uid, $feature)) {
				continue;
			}

			$menu[] = [
				'url'      => $entries[$key][0],
				'icon'     => $entries[$key][1],
				'label'    => $entries[$key][2],
				'selected' => $key == $selected,
				'desktop'  => $key == self::DECK,
			];
		}

		if (empty($menu)) {
			return [];
		}

		array_unshift($menu, [
			'url'      => 'network',
			'icon'     => 'ri-home-5-line',
			'label'    => $this->l10n->t('Home'),
			'selected' => $selected == self::HOME,
			'desktop'  => false,
		]);

		return $menu;
	}
}
