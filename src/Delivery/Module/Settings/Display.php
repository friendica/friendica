<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Settings;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Content\ContactSelector;
use Friendica\Feature\Channel\Collection\Timelines;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Feature\Channel\Entity\Channel;
use Friendica\Feature\Channel\Entity\UserDefinedChannel;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Feature\Channel\Factory\Channel as ChannelFactory;
use Friendica\Feature\Channel\Factory\Community as CommunityFactory;
use Friendica\Feature\Channel\Factory\Network as NetworkFactory;
use Friendica\Feature\Channel\Factory\Timeline as TimelineFactory;
use Friendica\Feature\Channel\Repository;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Theme\ThemeHelper;
use Friendica\Domain\Post\Event;
use Friendica\Base\Event\DisplaySettingsPostEvent;
use Psr\EventDispatcher\EventDispatcherInterface;
use Friendica\Feature\Channel\Engagement;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\BaseSettings;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\ForbiddenException;

/**
 * Module to update user settings
 */
class Display extends BaseSettings
{
	/** @var ChannelFactory */
	protected $channel;
	/** @var Repository\UserDefinedChannel */
	protected $userDefinedChannel;
	/** @var CommunityFactory */
	protected $community;
	/** @var NetworkFactory */
	protected $network;
	/** @var TimelineFactory */
	protected $timeline;

	public function __construct(
		Repository\UserDefinedChannel $userDefinedChannel,
		NetworkFactory $network,
		CommunityFactory $community,
		ChannelFactory $channel,
		TimelineFactory $timeline,
		private readonly SystemMessages $systemMessages,
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly IManageConfigValues $config,
		private readonly EventDispatcherInterface $eventDispatcher,
		private readonly ThemeHelper $themeHelper,
		IHandleUserSessions $session,
		Page $page,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($session, $page, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
		$this->timeline           = $timeline;
		$this->channel            = $channel;
		$this->community          = $community;
		$this->network            = $network;
		$this->userDefinedChannel = $userDefinedChannel;
	}

	protected function post(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		self::checkFormSecurityTokenRedirectOnError('/settings/display', 'settings_display');

		$user = User::getById($uid);

		$theme                    = trim($request['theme']);
		$mobile_theme             = trim($request['mobile_theme'] ?? '');
		$enable_smile             = (bool) $request['enable_smile'];
		$enable_spa               = (bool) $request['enable_spa'];
		$enable                   = (array) $request['enable'];
		$bookmark                 = (array) $request['bookmark'];
		$channel_languages        = (array) $request['channel_languages'];
		$filter_timeline_language = (bool) $request['filter_timeline_language'];
		$timeline_languages       = array_values(array_intersect((array) ($request['timeline_languages'] ?? []), array_keys($this->l10n->getLanguageCodes())));
		$timeline_channels        = isset($request['timeline_channels']) ? (array) $request['timeline_channels'] : null;
		$filter_channels          = isset($request['filter_channels']) ? (array) $request['filter_channels'] : null;
		$first_day_of_week        = (int) $request['first_day_of_week'];
		$calendar_default_view    = trim($request['calendar_default_view']);
		$infinite_scroll          = (bool) $request['infinite_scroll'];
		$enable_smart_threading   = (bool) $request['enable_smart_threading'];
		$enable_dislike           = (bool) $request['enable_dislike'];
		$display_resharer         = (bool) $request['display_resharer'];
		$stay_local               = (bool) $request['stay_local'];
		$compact_timeline         = ConversationRenderer::normalizeCommentsMode($request['compact_timeline']);
		$click_to_display         = (bool) $request['click_to_display'];
		$widgets_as_menu          = (bool) $request['widgets_as_menu'];
		$hide_empty_descriptions  = (bool) $request['hide_empty_descriptions'];
		$hide_custom_emojis       = (bool) $request['hide_custom_emojis'];
		$platform_icon_style      = (int) $request['platform_icon_style'];
		$show_page_drop           = (bool) $request['show_page_drop'];
		$display_eventlist        = (bool) $request['display_eventlist'];
		$preview_mode             = (int) $request['preview_mode'];
		$update_content           = (int) $request['update_content'];
		$seen_delay               = max(0, (int) $request['seen_delay']);
		$embed_external_media     = (bool) $request['embed_external_media'];
		$embed_media              = (bool) $request['embed_media'];
		$widget_timelineorder     = trim($request['widget_timelineorder']);
		$menu_timelineorder       = trim($request['menu_timelineorder']);
		$widget_timeline_reset    = (bool) $request['widget_timeline_reset'];
		$menu_timeline_reset      = (bool) $request['menu_timeline_reset'];

		$font = is_string($request['font'] ?? null) ? trim($request['font']) : '';
		if (!in_array($font, Page::ACCESSIBILITY_FONTS, true)) {
			$font = '';
		}

		$attachment_icons = is_string($request['attachment_icons'] ?? null) ? trim($request['attachment_icons']) : '';
		if (!in_array($attachment_icons, Page::ACCESSIBILITY_ATTACHMENT_ICONS, true)) {
			$attachment_icons = '';
		}

		$text_spacing = is_string($request['text_spacing'] ?? null) ? trim($request['text_spacing']) : '';
		if (!in_array($text_spacing, Page::ACCESSIBILITY_TEXT_SPACINGS, true)) {
			$text_spacing = '';
		}

		$enabled_timelines = [];
		foreach ($enable as $code => $enabled) {
			if ($enabled) {
				$enabled_timelines[] = $code;
			}
		}

		$network_timelines = [];
		foreach ($bookmark as $code => $bookmarked) {
			if ($bookmarked) {
				$network_timelines[] = $code;
			}
		}

		$itemspage_network = !empty($request['itemspage_network'])
			? intval($request['itemspage_network'])
			: $this->config->get('system', 'itemspage_network');
		if ($itemspage_network > 100) {
			$itemspage_network = 100;
		}
		$itemspage_mobile_network = !empty($request['itemspage_mobile_network'])
			? intval($request['itemspage_mobile_network'])
			: $this->config->get('system', 'itemspage_network_mobile');
		if ($itemspage_mobile_network > 100) {
			$itemspage_mobile_network = 100;
		}

		if ($mobile_theme !== '') {
			$this->pConfig->set($uid, 'system', 'mobile_theme', $mobile_theme);
		}

		$this->pConfig->set($uid, 'system', 'itemspage_network', $itemspage_network);
		$this->pConfig->set($uid, 'system', 'itemspage_mobile_network', $itemspage_mobile_network);
		$this->pConfig->set($uid, 'system', 'update_content', $update_content);
		$this->pConfig->set($uid, 'system', 'seen_delay', $seen_delay);
		$this->pConfig->set($uid, 'system', 'no_smilies', !$enable_smile);
		$this->pConfig->set($uid, 'system', 'enable_spa', $enable_spa);
		$this->pConfig->set($uid, 'system', 'infinite_scroll', $infinite_scroll);
		$this->pConfig->set($uid, 'system', 'no_smart_threading', !$enable_smart_threading);
		$this->pConfig->set($uid, 'system', 'hide_dislike', !$enable_dislike);
		$this->pConfig->set($uid, 'system', 'display_resharer', $display_resharer);
		$this->pConfig->set($uid, 'system', 'stay_local', $stay_local);
		$this->pConfig->set($uid, 'system', 'compact_timeline', $compact_timeline);
		$this->pConfig->set($uid, 'system', 'click_to_display', $click_to_display);
		$this->pConfig->set($uid, 'system', 'widgets_as_menu', $widgets_as_menu);
		$this->pConfig->set($uid, 'system', 'show_page_drop', $show_page_drop);
		$this->pConfig->set($uid, 'system', 'display_eventlist', $display_eventlist);
		$this->pConfig->set($uid, 'system', 'preview_mode', $preview_mode);
		$this->pConfig->set($uid, 'system', 'embed_external_media', $embed_external_media);
		if ($embed_external_media) {
			$this->pConfig->set($uid, 'system', 'embed_media', $embed_media);
		}
		if ($widget_timeline_reset) {
			$this->pConfig->delete($uid, 'system', 'widget_timeline_order');
		} else {
			$this->pConfig->set($uid, 'system', 'widget_timeline_order', $widget_timelineorder);
		}
		if ($menu_timeline_reset) {
			$this->pConfig->delete($uid, 'system', 'menu_timeline_order');
		} else {
			$this->pConfig->set($uid, 'system', 'menu_timeline_order', $menu_timelineorder);
		}
		$this->pConfig->set($uid, 'system', 'network_timelines', $network_timelines);
		$this->pConfig->set($uid, 'system', 'enabled_timelines', $enabled_timelines);
		$this->pConfig->set($uid, 'channel', 'languages', $channel_languages);
		$this->pConfig->set($uid, 'system', 'filter_timeline_language', $filter_timeline_language);
		if ($filter_timeline_language) {
			$this->pConfig->set($uid, 'system', 'timeline_languages', $timeline_languages);
		}

		if (!is_null($timeline_channels)) {
			$this->pConfig->set($uid, 'channel', 'timeline_channels', $timeline_channels);
		}
		if (!is_null($filter_channels)) {
			$this->pConfig->set($uid, 'channel', 'filter_channels', $filter_channels);
		}

		$this->pConfig->set($uid, 'accessibility', 'hide_empty_descriptions', $hide_empty_descriptions);
		$this->pConfig->set($uid, 'accessibility', 'hide_custom_emojis', $hide_custom_emojis);
		$this->pConfig->set($uid, 'accessibility', 'platform_icon_style', $platform_icon_style);
		foreach (['font' => $font, 'text_spacing' => $text_spacing, 'attachment_icons' => $attachment_icons] as $key => $value) {
			if ($value === '') {
				$this->pConfig->delete($uid, 'accessibility', $key);
			} else {
				$this->pConfig->set($uid, 'accessibility', $key, $value);
			}
		}

		$this->pConfig->set($uid, 'calendar', 'first_day_of_week', $first_day_of_week);
		$this->pConfig->set($uid, 'calendar', 'default_view', $calendar_default_view);

		if (in_array($theme, $this->themeHelper->getAllowedList())) {
			if ($theme == $user['theme']) {
				// call theme_post only if theme has not been changed
				$this->themeHelper->saveSettings($theme, $request);
			} else {
				User::update(['theme' => $theme], $uid);
			}
		} else {
			$this->systemMessages->addNotice($this->t('The theme you chose isn\'t available.'));
		}

		$this->eventDispatcher->dispatch(new DisplaySettingsPostEvent($request));

		$this->baseUrl->redirect('settings/display');
	}

	protected function content(array $request = []): string
	{
		parent::content();

		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		$default_theme = $this->config->get('system', 'theme');
		if (!$default_theme) {
			$default_theme = 'default';
		}

		$default_mobile_theme = $this->config->get('system', 'mobile-theme');
		if (!$default_mobile_theme) {
			$default_mobile_theme = 'none';
		}

		$user = User::getById($uid);

		$allowed_themes = $this->themeHelper->getAllowedList();

		$themes        = [];
		$mobile_themes = ['---' => $this->t('No special theme for mobile devices')];
		foreach ($allowed_themes as $theme) {
			$is_experimental = file_exists('view/theme/' . $theme . '/experimental');
			$is_unsupported  = file_exists('view/theme/' . $theme . '/unsupported');
			$is_mobile       = file_exists('view/theme/' . $theme . '/mobile');
			if (!$is_experimental || $this->config->get('experimental', 'exp_themes')) {
				$theme_name = ucfirst((string) $theme);
				if ($is_unsupported) {
					$theme_name = $this->t('%s - (Unsupported)', $theme_name);
				} elseif ($is_experimental) {
					$theme_name = $this->t('%s - (Experimental)', $theme_name);
				}

				if ($is_mobile) {
					$mobile_themes[$theme] = $theme_name;
				} else {
					$themes[$theme] = $theme_name;
				}
			}
		}

		$theme_selected        = $user['theme'] ?: $default_theme;
		$mobile_theme_selected = $this->session->get('mobile-theme', $default_mobile_theme);

		$itemspage_network        = intval($this->pConfig->get($uid, 'system', 'itemspage_network'));
		$itemspage_network        = (($itemspage_network > 0 && $itemspage_network < 101) ? $itemspage_network : $this->config->get('system', 'itemspage_network'));
		$itemspage_mobile_network = intval($this->pConfig->get($uid, 'system', 'itemspage_mobile_network'));
		$itemspage_mobile_network = (($itemspage_mobile_network > 0 && $itemspage_mobile_network < 101) ? $itemspage_mobile_network : $this->config->get('system', 'itemspage_network_mobile'));

		$update_content  = (int) $this->pConfig->get($uid, 'system', 'update_content');
		$update_contents = [
			0 => $this->t('Don\'t update'),
			1 => $this->t('Update at the top of the page'),
			2 => $this->t('Always update'),
		];
		$seen_delay             = (int) $this->pConfig->get($uid, 'system', 'seen_delay', 5);
		$enable_smile           = !$this->pConfig->get($uid, 'system', 'no_smilies', false);
		$enable_spa             = $this->pConfig->get($uid, 'system', 'enable_spa', false);
		$infinite_scroll        = $this->pConfig->get($uid, 'system', 'infinite_scroll', true);
		$enable_smart_threading = !$this->pConfig->get($uid, 'system', 'no_smart_threading', false);
		$enable_dislike         = !$this->pConfig->get($uid, 'system', 'hide_dislike', false);
		$display_resharer       = $this->pConfig->get($uid, 'system', 'display_resharer', false);
		$stay_local             = $this->pConfig->get($uid, 'system', 'stay_local', true);
		$compact_timeline       = ConversationRenderer::normalizeCommentsMode($this->pConfig->get($uid, 'system', 'compact_timeline', ConversationRenderer::COMMENTS_MODE_ALL));
		$comments_modes         = [
			ConversationRenderer::COMMENTS_MODE_ALL     => $this->t('Show all comments'),
			ConversationRenderer::COMMENTS_MODE_COMPACT => $this->t('Compact conversation view: only comments from the thread author and yourself that form coherent conversation threads'),
			ConversationRenderer::COMMENTS_MODE_HIDDEN  => $this->t('Hide comments in feeds'),
		];
		$click_to_display     = $this->pConfig->get($uid, 'system', 'click_to_display', false);
		$widgets_as_menu      = $this->pConfig->get($uid, 'system', 'widgets_as_menu', false);
		$show_page_drop       = $this->pConfig->get($uid, 'system', 'show_page_drop', true);
		$display_eventlist    = $this->pConfig->get($uid, 'system', 'display_eventlist', true);
		$embed_external_media = $this->pConfig->get($uid, 'system', 'embed_external_media', true);
		$embed_media          = $this->pConfig->get($uid, 'system', 'embed_media', false);

		$hide_empty_descriptions = $this->pConfig->get($uid, 'accessibility', 'hide_empty_descriptions', false);
		$hide_custom_emojis      = $this->pConfig->get($uid, 'accessibility', 'hide_custom_emojis', false);
		$platform_icon_style     = $this->pConfig->get($uid, 'accessibility', 'platform_icon_style', ContactSelector::SVG_COLOR_BLACK);
		$platform_icon_styles    = [
			ContactSelector::SVG_DISABLED    => $this->t('Disabled'),
			ContactSelector::SVG_COLOR_BLACK => $this->t('Color/Black'),
			ContactSelector::SVG_BLACK       => $this->t('Black'),
			ContactSelector::SVG_COLOR_WHITE => $this->t('Color/White'),
			ContactSelector::SVG_WHITE       => $this->t('White'),
		];

		$font_names = [
			'opendyslexic'          => 'OpenDyslexic',
			'atkinson-hyperlegible' => 'Atkinson Hyperlegible',
			'lexend'                => 'Lexend',
			'luciole'               => 'Luciole',
			'andika'                => 'Andika',
		];

		$font  = $this->pConfig->get($uid, 'accessibility', 'font', '');
		$fonts = ['' => $this->t('Theme default')];
		foreach (Page::ACCESSIBILITY_FONTS as $font_key) {
			$fonts[$font_key] = $font_names[$font_key];
		}

		$text_spacing  = $this->pConfig->get($uid, 'accessibility', 'text_spacing', '');
		$text_spacings = [
			''          => $this->t('Theme default'),
			'increased' => $this->t('Increased'),
			'large'     => $this->t('Large'),
		];
		$attachment_icons      = $this->pConfig->get($uid, 'accessibility', 'attachment_icons', '');
		$attachment_icon_modes = [
			''           => $this->t('Color'),
			'monochrome' => $this->t('Monochrome'),
			'none'       => $this->t('Disabled'),
		];

		$preview_mode  = $this->pConfig->get($uid, 'system', 'preview_mode', BBCode::PREVIEW_AUTO);
		$preview_modes = [
			BBCode::PREVIEW_NONE     => $this->t('No preview'),
			BBCode::PREVIEW_NO_IMAGE => $this->t('No image'),
			BBCode::PREVIEW_SMALL    => $this->t('Small Image'),
			BBCode::PREVIEW_LARGE    => $this->t('Large Image'),
			BBCode::PREVIEW_AUTO     => $this->t('Automatic image size'),
		];

		$bookmarked_timelines     = $this->pConfig->get($uid, 'system', 'network_timelines', $this->getAvailableTimelines($uid, true)->column('code'));
		$enabled_timelines        = $this->pConfig->get($uid, 'system', 'enabled_timelines', $this->getAvailableTimelines($uid, false)->column('code'));
		$channel_languages        = User::getWantedLanguages($uid);
		$languages                = $this->l10n->getLanguageCodes(true, true);
		$filter_timeline_language = $this->pConfig->get($uid, 'system', 'filter_timeline_language', false);
		$timeline_languages       = $this->pConfig->get($uid, 'system', 'timeline_languages') ?? [User::getLanguageCode($uid)];
		$timeline_channels        = $this->pConfig->get($uid, 'channel', 'timeline_channels') ?? [];
		$filter_channels          = $this->pConfig->get($uid, 'channel', 'filter_channels')   ?? [];

		$channels = [];
		if ($this->config->get('system', 'system_channel_cache')) {
			foreach ($this->channel->getTimelines($uid) as $channel) {
				if (!in_array($channel->code, [Channel::FORYOU, Channel::QUIETSHARERS])) {
					$channels[$channel->code] = $channel->label;
				}
			}
		}

		$filter = [];
		if ($this->config->get('system', 'channel_cache')) {
			foreach ($this->userDefinedChannel->selectByUid($uid) as $channel) {
				$filter[$channel->code] = $channel->label;
				if (in_array($channel->circle, [UserDefinedChannel::CIRCLE_GLOBAL, UserDefinedChannel::CIRCLE_FOLLOWERS])) {
					$channels[$channel->code] = $channel->label;
				}
			}
		}

		$timelines = [];
		foreach ($this->getAvailableTimelines($uid) as $timeline) {
			$timelines[] = [
				'enable'   => ["enable[{$timeline->code}]", $timeline->label, in_array($timeline->code, $enabled_timelines), $timeline->description],
				'bookmark' => ["bookmark[{$timeline->code}]", $timeline->label, in_array($timeline->code, $bookmarked_timelines), $timeline->description],
			];
		}
		/*  GET CUSTOM TIMELINE ORDERS IF ANY
			=================================
			First we see if there is a custom order saved in user prefs, if there is we set working array to that.
			If we have an array create a temporary array with the items in the correct order.
			Lastly we modify the $timelines array with our new order for "enable", "bookmark", or both.
		*/
		$widget_timeline_order = json_decode((string) $this->pConfig->get($uid, 'system', 'widget_timeline_order'));
		$menu_timeline_order   = json_decode((string) $this->pConfig->get($uid, 'system', 'menu_timeline_order'));
		$temp_widget_order     = [];
		$temp_menu_order       = [];
		// do the sidebar widget order first...
		if (!empty($widget_timeline_order)) {
			$tmp = [];
			$xtr = [];
			foreach ($widget_timeline_order as $order) {
				foreach ($timelines as $timeline) {
					$name = str_replace(['enable[',']'], '', $timeline['enable'][0]);
					if ($name == $order) {
						$tmp[]['enable'] = $timeline['enable'];
					}
				}
			}
			// there could be custom or add-on channels not in our array, append those
			foreach ($timelines as $timeline) {
				$name = str_replace(['enable[',']'], '', $timeline['enable'][0]);
				if (!in_array($name, $widget_timeline_order)) {
					$xtr[]['enable'] = $timeline['enable'];
				}
			}
			// combine our two temp arrays into one big temp array
			$temp_widget_order = array_merge($tmp, $xtr);
		}
		// do the top menu order next...
		if (!empty($menu_timeline_order)) {
			$tmp = [];
			$xtr = [];
			foreach ($menu_timeline_order as $order) {
				foreach ($timelines as $timeline) {
					$name = str_replace(['bookmark[',']'], '', $timeline['bookmark'][0]);
					if ($name == $order) {
						$tmp[]['bookmark'] = $timeline['bookmark'];
					}
				}
			}
			// there could be custom or add-on channels unaccounted for in our array, append them
			foreach ($timelines as $timeline) {
				$name = str_replace(['bookmark[',']'], '', $timeline['bookmark'][0]);
				if (!in_array($name, $menu_timeline_order)) {
					$xtr[]['bookmark'] = $timeline['bookmark'];
				}
			}
			// combine our two temp arrays into one big temp array
			$temp_menu_order = array_merge($tmp, $xtr);
		}
		/*  now we need to alter the original timelines array directly...
			in theory populated temp arrays should be same length as timelines
		*/
		for ($t = 0; $t < count($timelines);$t++) {
			// only mod from populated widget array
			if (count($temp_widget_order) > 0) {
				$timelines[$t]['enable'] = $temp_widget_order[$t]['enable'];
			}
			// only mod from populated menu array
			if (count($temp_menu_order) > 0) {
				$timelines[$t]['bookmark'] = $temp_menu_order[$t]['bookmark'];
			}
		}

		$first_day_of_week = $this->pConfig->get($uid, 'calendar', 'first_day_of_week', 0);
		$weekdays          = [
			0 => $this->t('Sunday'),
			1 => $this->t('Monday'),
			2 => $this->t('Tuesday'),
			3 => $this->t('Wednesday'),
			4 => $this->t('Thursday'),
			5 => $this->t('Friday'),
			6 => $this->t('Saturday'),
		];

		$calendar_default_view = $this->pConfig->get($uid, 'calendar', 'default_view', 'month');
		$calendarViews         = Event::getCalendarViews();

		$theme_config = $this->themeHelper->getSettingsContent($theme_selected) ?? '';

		$tpl = Renderer::getMarkupTemplate('settings/display.tpl');
		return Renderer::replaceMacros($tpl, [
			'$ptitle'              => $this->t('Display Settings'),
			'$submit'              => $this->t('Save Settings'),
			'$d_cset'              => $this->t('Content Settings'),
			'$stitle'              => $this->t('Theme settings'),
			'$themes_title'        => $this->t('Themes'),
			'$themes_settings_for' => $this->t('Settings for %s', Strings::ucFirst($theme_selected)),
			'$theme_changed_text'  => $this->t('Note: If you switch the theme, you need to save changes before you can see the settings for the new theme below.'),
			'$timeline_title'      => $this->t('Timelines'),
			'$channel_title'       => $this->t('Channels'),
			'$calendar_title'      => $this->t('Calendar'),
			'$sortable'            => $this->t('Drag to reorder, use arrow buttons on each item, or tab to item with keyboard and move up/down with arrow keys'),
			'$reset_widget'        => [
				'0' => 'widget_timeline_reset',
				'1' => $this->t('Reset order'),
			],
			'$reset_menu' => [
				'0' => 'menu_timeline_reset',
				'1' => $this->t('Reset order'),
			],

			'$form_security_token' => self::getFormSecurityToken('settings_display'),
			'$uid'                 => $uid,

			'$theme'        => ['theme', $this->t('Theme'), $theme_selected, '', $themes, true],
			'$mobile_theme' => ['mobile_theme', $this->t('Mobile theme'), $mobile_theme_selected, '', $mobile_themes, false],
			'$theme_config' => $theme_config,

			'$itemspage_network'        => ['itemspage_network', $this->t('Number of items to display per page:'), $itemspage_network, $this->t('Maximum of 100 items')],
			'$itemspage_mobile_network' => ['itemspage_mobile_network', $this->t('Number of items to display per page when viewed from mobile device:'), $itemspage_mobile_network, $this->t('Maximum of 100 items')],
			'$update_content'           => ['update_content', $this->t('Regularly update the timeline'), $update_content, $this->t('Controls whether new content on network, community and channels is added on top of the timeline. The display page is never updated automatically.'), $update_contents, false],
			'$seen_delay'               => ['seen_delay', $this->t('Mark visible posts as seen after (seconds)'), $seen_delay, $this->t('Posts from groups, feeds and video channels stay unseen in the timeline until they were visible for this time or until you interact with them. With 0, only an interaction marks them as seen.'), false, 'min="0" step="1"', 'number'],
			'$enable_smile'             => ['enable_smile', $this->t('Display emojis'), $enable_smile, $this->t('When enabled, emoticons are replaced with matching emojis.')],
			'$enable_spa'               => ['enable_spa', $this->t('Enable SPA mode'), $enable_spa, $this->t('Warning - Experimental feature: This may lead to errors or unexpected behaviour. When enabled, supported pages are loaded by replacing only the main content instead of reloading the whole browser page, which makes navigation faster.')],
			'$infinite_scroll'          => ['infinite_scroll', $this->t('Infinite scroll'), $infinite_scroll, $this->t('Automatic fetch new items when reaching the page end.')],
			'$enable_smart_threading'   => ['enable_smart_threading', $this->t('Enable Smart Threading'), $enable_smart_threading, $this->t('Enable the automatic suppression of extraneous thread indentation.')],
			'$enable_dislike'           => ['enable_dislike', $this->t('Display the Dislike feature'), $enable_dislike, $this->t('Display the Dislike button and dislike reactions on posts and comments.')],
			'$display_resharer'         => ['display_resharer', $this->t('Display the resharer'), $display_resharer, $this->t('Display the first resharer as icon and text on a reshared item.')],
			'$stay_local'               => ['stay_local', $this->t('Stay local'), $stay_local, $this->t("Don't go to a remote system when following a contact link.")],
			'$compact_timeline'         => ['compact_timeline', $this->t('Comments in timelines'), $compact_timeline, $this->t('Controls which comments are shown below posts on all pages that list posts, like timelines, profiles and contact pages. "Compact conversation view" hides replies to filtered-out comments, "Hide comments in feeds" shows no comments at all. Single post pages always show the full conversation.'), $comments_modes, false],
			'$click_to_display'         => ['click_to_display', $this->t('Open the post when clicking it'), $click_to_display, $this->t('Clicking the text of a post opens its own page. On that page, clicking a comment focuses it.')],
			'$widgets_as_menu'          => ['widgets_as_menu', $this->t('Show circles, channels, tags and folders as a menu'), $widgets_as_menu, $this->t('Instead of expandable widgets in the sidebar, these entries are shown as a menu at the top of the sidebar. Each entry opens an overview page.')],
			'$show_page_drop'           => ['show_page_drop', $this->t('Show the post deletion checkbox'), $show_page_drop, $this->t("Display the checkbox for the post deletion on the network page.")],
			'$display_eventlist'        => ['display_eventlist', $this->t('Display the event list'), $display_eventlist, $this->t("Display the birthday reminder and event list on the network page.")],
			'$preview_mode'             => ['preview_mode', $this->t('Link preview mode'), $preview_mode, $this->t('Appearance of the link preview that is added to each post with a link.'), $preview_modes, false],
			'$hide_empty_descriptions'  => ['hide_empty_descriptions', $this->t('Hide pictures with empty alternative text'), $hide_empty_descriptions, $this->t("Don't display pictures that are missing the alternative text.")],
			'$hide_custom_emojis'       => ['hide_custom_emojis', $this->t('Hide custom emojis'), $hide_custom_emojis, $this->t("Don't display custom emojis.")],
			'$platform_icon_style'      => ['platform_icon_style', $this->t('Platform icons style'), $platform_icon_style, $this->t('Style of the platform icons'), $platform_icon_styles, false],
			'$font'                     => ['font', $this->t('Font'), $font, $this->t('Replace the font of the theme with a font that is easier to read. OpenDyslexic is designed for people with dyslexia, Atkinson Hyperlegible and Luciole for people with low vision, Lexend for a smoother reading flow, Andika for beginning readers.'), $fonts, false],
			'$text_spacing'             => ['text_spacing', $this->t('Text spacing'), $text_spacing, $this->t('Increase the spacing between letters, words and lines to make texts easier to read. "Large" corresponds to the text spacing values of WCAG 2.1 success criterion 1.4.12.'), $text_spacings, false],
			'$attachment_icons'         => ['attachment_icons', $this->t('Attachment icons style'), $attachment_icons, $this->t('Style of the file attachment icons'), $attachment_icon_modes, false],
			'$embed_external_media'     => ['embed_external_media', $this->t('Embed external media'), $embed_external_media, $this->t('When enabled, media from external sources will be embedded in posts, like for example YouTube or PeerTube videos. When disabled, external media is shown as an attachment or a link.')],
			'$embed_media'              => ['embed_media', $this->t('Embed supported media'), $embed_media, $this->t('When enabled, remote media will be embedded in the post instead of using the local player if this is supported by the remote system. This is useful for media where the remote player is better than the local one, like for example Peertube videos.'), $embed_external_media ? '' : 'disabled'],
			'$filter_timeline_language' => ['filter_timeline_language', $this->t('Filter timeline by language'), $filter_timeline_language, $this->t('When enabled, only posts in the selected languages are shown in the network timeline.')],
			'$timeline_languages'       => ['timeline_languages[]', $this->t('Timeline languages:'), $timeline_languages, $this->t('Select all the languages you want to see in your timelines. "Undetermined" describes all posts for which no language information was detected (e.g. posts with just an image or too little text to be sure of the language).'), $languages, 'multiple'],

			'$timeline_label'       => $this->t('Label'),
			'$timeline_descriptiom' => $this->t('Description'),
			'$timeline_enable'      => $this->t('Channels Widget'),
			'$timeline_bookmark'    => $this->t('Top Menu'),
			'$timelines'            => $timelines,
			'$timeline_explanation' => $this->t('Enable timelines that you want to see in the channels widget. Bookmark timelines that you want to see in the top menu.'),

			'$channel_languages'     => ['channel_languages[]', $this->t('Channel languages:'), $channel_languages, $this->t('Select all the languages you want to see in your channels. "Unspecified" describes all posts for which no language information was detected (e.g. posts with just an image or too little text to be sure of the language). If you want to see all languages, you will need to select all items in the list.'), $languages, 'multiple'],
			'$timeline_channels'     => ['timeline_channels[]', $this->t('Timeline channels:'), $timeline_channels, $this->t('Select all the channels that you want to see in your network timeline.'), $channels, 'multiple'],
			'$has_timeline_channels' => !empty($channels),
			'$filter_channels'       => ['filter_channels[]', $this->t('Filter channels:'), $filter_channels, $this->t('Select all the channels that you want to use as a filter for your network timeline. All posts from these channels will be hidden. For technical reasons postings that are older than %s will not be filtered.', $this->l10n->dateTime(Engagement::getCreationDateLimit(false)), 'r'), $filter, 'multiple'],
			'$has_filter_channels'   => !empty($filter),

			'$first_day_of_week'     => ['first_day_of_week', $this->t('Beginning of week:'), $first_day_of_week, '', $weekdays, false],
			'$calendar_default_view' => ['calendar_default_view', $this->t('Default calendar view:'), $calendar_default_view, $this->t('This setting is also updated whenever you switch the view in your calendar.'), $calendarViews, false],
		]);
	}

	private function getAvailableTimelines(int $uid, bool $only_network = false): Timelines
	{
		$timelines = [];

		foreach ($this->network->getTimelines('') as $channel) {
			$timelines[] = $channel;
		}

		if ($only_network) {
			return new Timelines($timelines);
		}

		foreach ($this->channel->getTimelines($uid) as $channel) {
			$timelines[] = $channel;
		}

		foreach ($this->userDefinedChannel->selectByUid($uid) as $channel) {
			$timelines[] = $channel;
		}

		foreach ($this->community->getTimelines(true) as $community) {
			$timelines[] = $community;
		}

		return new Timelines($timelines);
	}
}
