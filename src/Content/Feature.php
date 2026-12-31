<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Content;

use Friendica\DI;
use Friendica\Event\FeatureEnabledEvent;
use Friendica\Event\FeatureGetEvent;

class Feature
{
	public const ADD_ABSTRACT         = 'add_abstract';
	public const CATEGORIES           = 'categories';
	public const COMMUNITY            = 'community';
	public const EXPLICIT_MENTIONS    = 'explicit_mentions';
	public const FEDERATED_CATEGORIES = 'federated_categories';
	public const MEMBER_SINCE         = 'profile_membersince';
	public const PUBLIC_CALENDAR      = 'public_calendar';
	public const SUMMARY              = 'summary';
	public const TAGCLOUD             = 'tagadelic';
	// The different widgets:
	public const ACCOUNTS      = 'accounts';
	public const ARCHIVE       = 'archive';
	public const CIRCLES       = 'circles';
	public const CHANNELS      = 'channels';
	public const DECK          = 'deck';
	public const FOLDERS       = 'folders';
	public const GROUPS        = 'forumlist_profile';
	public const PAGES         = 'pages';
	public const NETWORKS      = 'networks';
	public const NOSHARER      = 'nosharer';
	public const SEARCHES      = 'searches';
	public const TRENDING_TAGS = 'trending_tags';

	/**
	 * Widgets on the network page, in their default order
	 */
	public const NETWORK_WIDGETS = [
		self::CIRCLES,
		self::GROUPS,
		self::PAGES,
		self::ARCHIVE,
		self::NETWORKS,
		self::ACCOUNTS,
		self::CHANNELS,
		self::SEARCHES,
		self::FOLDERS,
		self::NOSHARER,
		self::TRENDING_TAGS,
		self::DECK,
	];

	/**
	 * Sort the widgets by the order that the user had stored
	 *
	 * Widgets that are missing in the stored order were added after the user had saved it,
	 * they are appended in their default order. Stored entries that aren't a widget anymore are dropped.
	 *
	 * @param array    $order   Stored order of the feature names
	 * @param string[] $widgets Feature names of the widgets in their default order
	 * @return string[]
	 */
	public static function sortWidgets(array $order, array $widgets): array
	{
		return array_values(array_unique(array_merge(array_intersect($order, $widgets), $widgets)));
	}

	/**
	 * check if feature is enabled
	 *
	 * @param integer $uid     user id
	 * @param string  $feature feature
	 * @return boolean
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function isEnabled(int $uid, $feature): bool
	{
		$config          = DI::config();
		$pConfig         = DI::pConfig();
		$eventDispatcher = DI::eventDispatcher();

		if (!$config->get('feature_lock', $feature, false)) {
			$enabled = $config->get('feature', $feature)        ?? self::getDefault($feature);
			$enabled = $pConfig->get($uid, 'feature', $feature) ?? $enabled;
		} else {
			$enabled = true;
		}

		$event = $eventDispatcher->dispatch(
			new FeatureEnabledEvent($uid, (string) $feature, (bool) $enabled),
		);

		return $event->isEnabled();
	}

	/**
	 * check if feature is enabled or disabled by default
	 *
	 * @param string $feature feature
	 * @return boolean
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function getDefault($feature)
	{
		foreach (self::get() as $cat) {
			foreach ($cat as $feat) {
				if (is_array($feat) && $feat[0] === $feature) {
					return $feat[3];
				}
			}
		}
		return false;
	}

	/**
	 * Get a list of all available features
	 *
	 * The array includes the setting group, the setting name,
	 * explanations for the setting and if it's enabled or disabled
	 * by default
	 *
	 * @param bool $filtered True removes any locked features
	 *
	 * @return array
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function get($filtered = true)
	{
		$l10n            = DI::l10n();
		$config          = DI::config();
		$eventDispatcher = DI::eventDispatcher();

		$arr = [
			// General
			'general' => [
				$l10n->t('General Features'),
				//array('expire', $l10n->t('Content Expiration'), $l10n->t('Remove old posts/comments after a period of time')),
				[self::COMMUNITY, $l10n->t('Display the community in the navigation'), $l10n->t('If enabled, the community can be accessed via the navigation menu. Independent from this setting, the community timelines can always be accessed via the channels.'), true, $config->get('feature_lock', self::COMMUNITY, false)],
			],

			// Post composition
			'composition' => [
				$l10n->t('Post Composition Features'),
				[self::EXPLICIT_MENTIONS, $l10n->t('Explicit Mentions'), $l10n->t('Add explicit mentions to comment box for manual control over who gets mentioned in replies.'), false, $config->get('feature_lock', Feature::EXPLICIT_MENTIONS, false)],
				[self::ADD_ABSTRACT,      $l10n->t('Add an abstract from ActivityPub content warnings'), $l10n->t('Add an abstract when commenting on a sensitive ActivityPub post that has a content warning. Abstracts are displayed as content warning on systems like Mastodon or Pleroma.'), false, $config->get('feature_lock', self::ADD_ABSTRACT, false)],
			],

			// Item tools
			'tools' => [
				$l10n->t('Post/Comment Tools'),
				[self::CATEGORIES, $l10n->t('Post Categories'),         $l10n->t('Add categories to your posts'), false, $config->get('feature_lock', self::CATEGORIES, false)],
				[self::FEDERATED_CATEGORIES, $l10n->t('Federated Categories'), $l10n->t('Display the categories that remote authors have assigned to their posts'), true, $config->get('feature_lock', self::FEDERATED_CATEGORIES, false)],
				[self::SUMMARY,    $l10n->t('Summary'),                 $l10n->t('Add a summary, abstract or spoiler text to your posts'), false, $config->get('feature_lock', self::SUMMARY, false)],
			],

			// Widget visibility on the network stream
			'network' => [
				$l10n->t('Network Widgets'),
				[self::CIRCLES, $l10n->t('Circles'), $l10n->t('Display posts that have been created by accounts of the selected circle.'), true, $config->get('feature_lock', self::CIRCLES, false)],
				[self::GROUPS, $l10n->t('Groups'), $l10n->t('Display posts that have been distributed by the selected group.'), true, $config->get('feature_lock', self::GROUPS, false)],
				[self::PAGES, $l10n->t('Pages'), $l10n->t('Display posts from Organization and News Pages.'), true, $config->get('feature_lock', self::PAGES, false)],
				[self::ARCHIVE, $l10n->t('Archives'), $l10n->t('Display an archive where posts can be selected by month and year.'), true, $config->get('feature_lock', self::ARCHIVE, false)],
				[self::NETWORKS, $l10n->t('Protocols'), $l10n->t('Display posts with the selected protocols.'), true, $config->get('feature_lock', self::NETWORKS, false)],
				[self::ACCOUNTS, $l10n->t('Account Types'), $l10n->t('Display posts done by accounts with the selected account type.'), true, $config->get('feature_lock', self::ACCOUNTS, false)],
				[self::CHANNELS, $l10n->t('Channels'), $l10n->t('Display posts in the system channels and user defined channels.'), true, $config->get('feature_lock', self::CHANNELS, false)],
				[self::SEARCHES, $l10n->t('Tags'), $l10n->t('Display posts that contain subscribed hashtags.'), true, $config->get('feature_lock', self::SEARCHES, false)],
				[self::FOLDERS, $l10n->t('Folders'), $l10n->t('Display a list of folders in which posts are stored.'), true, $config->get('feature_lock', self::FOLDERS, false)],
				[self::NOSHARER, $l10n->t('Own Contacts'), $l10n->t('Include or exclude posts from subscribed accounts. This widget is not visible on all channels.'), true, $config->get('feature_lock', self::NOSHARER, false)],
				[self::TRENDING_TAGS,  $l10n->t('Trending Tags'), $l10n->t('Display a list of the most popular tags in recent public posts.'), false, $config->get('feature_lock', self::TRENDING_TAGS, false)],
				[self::DECK, $l10n->t('Deck'), $l10n->t('Display a link to the deck that shows several timelines side by side. Only available with the frio theme.'), true, $config->get('feature_lock', self::DECK, false)],
			],

			// Advanced Profile Settings
			'advanced_profile' => [
				$l10n->t('Advanced Profile Settings'),
				[self::TAGCLOUD,     $l10n->t('Tag Cloud'),               $l10n->t('Provide a personal tag cloud on your profile page'), false, $config->get('feature_lock', self::TAGCLOUD, false)],
				[self::MEMBER_SINCE, $l10n->t('Display Membership Date'), $l10n->t('Display membership date in profile'), false, $config->get('feature_lock', self::MEMBER_SINCE, false)],
			],

			//Advanced Calendar Settings
			'advanced_calendar' => [
				$l10n->t('Advanced Calendar Settings'),
				[self::PUBLIC_CALENDAR, $l10n->t('Allow anonymous access to your calendar'), $l10n->t('Allows anonymous visitors to consult your calendar and your public events. Contact birthday events are private to you.'), false, $config->get('feature_lock', self::PUBLIC_CALENDAR, false)],
			],
		];

		// removed any locked features and remove the entire category if this makes it empty

		if ($filtered) {
			foreach ($arr as $k => $x) {
				$has_items = false;
				$kquantity = count($arr[$k]);
				for ($y = 0; $y < $kquantity; $y++) {
					if (is_array($arr[$k][$y])) {
						if ($arr[$k][$y][4] === false) {
							$has_items = true;
						} else {
							unset($arr[$k][$y]);
						}
					}
				}
				if (! $has_items) {
					unset($arr[$k]);
				}
			}
		}

		$event = $eventDispatcher->dispatch(
			new FeatureGetEvent($arr),
		);

		return $event->getFeatures();
	}
}
