<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FriendicaThemes\Frio;

use Friendica\Base\App\Mode;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Content\ContactSelector;
use Friendica\Delivery\Content\Text\Plaintext;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleSessions;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\DBA;
use Friendica\Base\Event\ContactPhotoMenuEvent;
use Friendica\Base\Event\DisplayItemEvent;
use Friendica\Base\Event\ItemPhotoMenuEvent;
use Friendica\Base\Event\NavInfoEvent;
use Friendica\Base\Event\PreparePostEndEvent;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Delivery\Theme\Event\ThemeStartEvent;
use Friendica\Delivery\Theme\InitializesPage;
use Friendica\Delivery\Theme\InstallableTheme;
use Friendica\Delivery\Theme\ProvidesThemeAdminSettings;
use Friendica\Delivery\Theme\ProvidesThemeSettings;
use Friendica\Delivery\Theme\ThemeBootstrap;
use Psr\Log\LoggerInterface;

/**
 * The theme frio
 *
 * The constructor must stay cheap: it runs on every request, no matter which theme is in use.
 *
 * @internal
 */
final class FrioTheme implements ThemeBootstrap, InitializesPage, InstallableTheme, ProvidesThemeSettings, ProvidesThemeAdminSettings
{
	/** The settings the users and the admins can change */
	private const SETTINGS = [
		'scheme',
		'scheme_accent',
		'nav_bg',
		'nav_icon_color',
		'link_color',
		'background_color',
		'contentbg_transp',
		'background_image',
		'bg_image_option',
		'login_bg_image',
		'login_bg_color',
		'always_open_compose',
		'enable_advancedcomposer',
		'show_nav_labels',
		'show_action_labels',
	];

	/** The values of the settings nobody has changed */
	private const DEFAULTS = [
		'always_open_compose'     => false,
		'enable_advancedcomposer' => false,
		'show_nav_labels'         => false,
		'show_action_labels'      => true,
	];

	private LoggerInterface $logger;

	private IManageConfigValues $config;

	private IManagePersonalConfigValues $pConfig;

	private IHandleUserSessions $userSession;

	private IHandleSessions $session;

	private L10n $l10n;

	private Mode $mode;

	private Page $page;

	private AppHelper $appHelper;

	public function getRequiredDependencies(): array
	{
		return [
			LoggerInterface::class,
			IManageConfigValues::class,
			IManagePersonalConfigValues::class,
			IHandleUserSessions::class,
			IHandleSessions::class,
			L10n::class,
			Mode::class,
			Page::class,
			AppHelper::class,
		];
	}

	public function getSubscribedEvents(): array
	{
		return [
			ContactPhotoMenuEvent::NAME => 'onContactPhotoMenu',
			DisplayItemEvent::NAME      => 'onDisplayItem',
			ItemPhotoMenuEvent::NAME    => 'onItemPhotoMenu',
			NavInfoEvent::NAME          => 'onNavInfo',
			PreparePostEndEvent::NAME   => 'onPreparePostEnd',
		];
	}

	public function initTheme(ThemeStartEvent $event): void
	{
		// Only here, so their names are taken only while frio is used
		require_once __DIR__ . '/../php/Image.php';
		require_once __DIR__ . '/../php/scheme.php';

		$container = $event->getContainer();

		$this->logger      = $container->get(LoggerInterface::class);
		$this->config      = $container->get(IManageConfigValues::class);
		$this->pConfig     = $container->get(IManagePersonalConfigValues::class);
		$this->userSession = $container->get(IHandleUserSessions::class);
		$this->session     = $container->get(IHandleSessions::class);
		$this->l10n        = $container->get(L10n::class);
		$this->mode        = $container->get(Mode::class);
		$this->page        = $container->get(Page::class);
		$this->appHelper   = $container->get(AppHelper::class);
	}

	public function initPage(): void
	{
		global $frio;
		$frio = 'view/theme/frio';

		Renderer::setActiveTemplateEngine('smarty3');

		// if the device is a mobile device set js is_mobile
		// variable so the js scripts can use this information
		if ($this->mode->isMobile()) {
			$this->page['htmlhead'] .= <<< EOT
				<script type="text/javascript">
					var is_mobile = 1;
				</script>
EOT;
		}
	}

	public function install(): void
	{
		$this->logger->info('installed theme frio');
	}

	public function uninstall(): void {}

	/**
	 * Replace friendica photo links
	 *
	 * This does replace the links to photos of other friendica users. Original the photos are linked to the photo
	 * page. Now they will linked directly to the photo file. This is necessary to use colorbox in the network stream.
	 */
	public function onPreparePostEnd(PreparePostEndEvent $event): void
	{
		$html      = $event->getHtml();
		$occurence = 0;
		$p         = Plaintext::getBoundariesPosition($html, '<a', '>');
		while ($p !== false && ($occurence++ < 500)) {
			$link    = substr($html, $p['start'], $p['end'] - $p['start']);
			$matches = [];

			preg_match('/\/photos\/[\w]+\/image\/([\w]+)/', $link, $matches);
			if ($matches) {
				// Replace the link for the photo's page with a direct link to the photo itself
				$newlink = str_replace($matches[0], "/photo/{$matches[1]}", $link);

				// Add a "quiet" parameter to any redir links to prevent the "XX welcomes YY" info boxes
				$newlink = (string) preg_replace('#href="([^"]+)/contact/redir/(\d+)&url=([^"]+)"#', 'href="$1/contact/redir/$2&quiet=1&url=$3"', $newlink);

				// Having any arguments to the link for Colorbox causes it to fetch base64 code instead of the image
				$newlink = (string) preg_replace('/\/[?&]zrl=([^&"]+)/', '', $newlink);

				$html = str_replace($link, $newlink, $html);
			}

			$p = Plaintext::getBoundariesPosition($html, '<a', '>', $occurence);
		}

		$event->setHtml($html);
	}

	/**
	 * Replace the links of the item photo menu to call the addToModal javascript function, so the pages can be loaded
	 * in a bootstrap modal
	 */
	public function onItemPhotoMenu(ItemPhotoMenuEvent $event): void
	{
		$menu = $event->getMenuArray();

		foreach ($menu as $k => $v) {
			if (str_starts_with((string) $v, 'message/new/')) {
				$menu[$k] = 'javascript:addToModal(\'' . $v . '\'); return false;';
			}
		}

		$event->setMenuArray($menu);
	}

	/**
	 * Replace the message link of the contact photo menu to call the addToModal javascript function, so the page can be
	 * loaded in a bootstrap modal.
	 *
	 * Additionally the profile, status and photo page links will be changed to don't open in a new tab if the contact
	 * is a friendica contact.
	 */
	public function onContactPhotoMenu(ContactPhotoMenuEvent $event): void
	{
		$contact = $event->getContact();
		$menu    = $event->getMenu();
		$cid     = $contact['id'];
		$pmlink  = !empty($menu['pm']) ? $menu['pm'][1] : '';

		// Set the indicator for opening the status, profile and photo pages in a new tab to false if the contact
		// a dfrn (friendica) contact. We do this because we can go back on foreign friendica pages through
		// friendicas "magic-link" which indicates a friendica user on foreign friendica servers as remote user or
		// visitor
		foreach ($menu as $k => $v) {
			if ($k === 'status' || $k === 'profile' || $k === 'photos') {
				$menu[$k][2] = $contact['network'] !== 'dfrn';
			}
		}

		// Add to pm link a new key with the value 'modal'. Later we can make conditions in the corresponding
		// templates (e.g. contact/entry.tpl)
		if (str_contains((string) $pmlink, 'message/new/' . $cid)) {
			$menu['pm'][3] = 'modal';
		}

		$event->setMenu($menu);
	}

	/**
	 * Construct remote nav menu
	 *
	 * It creates a remote baseurl form the session for remote users and friendica visitors. This url will be added to
	 * some of the nav links. With this behaviour the user will come back to her/his own pages on his/her friendica
	 * server. Not all possible links are available (notifications, administrator, manage, notes aren't available
	 * because we have no way the check remote permissions). Some links will point to the local pages because the user
	 * would expect local page (these pages are: search, community, help, apps, directory).
	 */
	public function onNavInfo(NavInfoEvent $event): void
	{
		if (!$this->mode->has(Mode::MAINTENANCEDISABLED)) {
			return;
		}

		$nav = $event->getNavArray();

		// get the homelink from the session
		$homelink = $this->userSession->getMyUrl();
		if (!$homelink) {
			$homelink = $this->session->get('visitor_home', '');
		}

		// since $userinfo isn't available for the hook we write it to the nav array
		// this isn't optimal because the contact query will be done now twice
		$fields = ['id', 'url', 'avatar', 'micro', 'name', 'nick', 'baseurl', 'updated'];
		if ($this->userSession->isAuthenticated()) {
			$remoteUser = Contact::selectFirst($fields, ['uid' => $this->userSession->getLocalUserId(), 'self' => true]);
		} elseif (!$this->userSession->getLocalUserId() && $this->userSession->getRemoteUserId()) {
			$remoteUser    = Contact::getById($this->userSession->getRemoteUserId(), $fields);
			$nav['remote'] = $this->l10n->t('Guest');
		} elseif ($this->userSession->getMyUrl()) {
			$remoteUser    = Contact::getByURL($homelink, null, $fields);
			$nav['remote'] = $this->l10n->t('Visitor');
		} else {
			$remoteUser = null;
		}

		if (DBA::isResult($remoteUser)) {
			$server_url = $remoteUser['baseurl'];
			$event->setUserinfoArray([
				'icon' => Contact::getMicro($remoteUser),
				'name' => $remoteUser['name'],
				'link' => [$server_url . '/profile/' . $remoteUser['nick'] . '/conversations', $this->l10n->t('Profile'), '', $this->l10n->t('My profile')],
			]);
		}

		if (!$this->userSession->getLocalUserId() && !empty($server_url) && !is_null($remoteUser)) {
			// user menu
			$nav['usermenu'][] = [$server_url . '/profile/' . $remoteUser['nick'] . '/photos', $this->l10n->t('Photos'), '', $this->l10n->t('My photos')];
			$nav['usermenu'][] = [$server_url . '/calendar/', $this->l10n->t('Calendar'), '', $this->l10n->t('Your calendar')];

			// navbar links
			// "Back" is exclusively visible when remote visiting another instance
			$nav['back']     = [$server_url, $this->l10n->t('Back home'), '', $this->l10n->t('Back to my instance')];
			$nav['network']  = [$server_url . '/network', $this->l10n->t('Home'), '', $this->l10n->t('Home')];
			$nav['calendar'] = [$server_url . '/calendar', $this->l10n->t('Calendar'), '', $this->l10n->t('Calendar')];
			$nav['messages'] = [$server_url . '/message', $this->l10n->t('Messages'), '', $this->l10n->t('Messages')];
			$nav['settings'] = [$server_url . '/settings', $this->l10n->t('Settings'), '', $this->l10n->t('Settings')];
			$nav['contacts'] = [$server_url . '/contact', $this->l10n->t('Contacts'), '', $this->l10n->t('Manage/edit friends and contacts')];
			$nav['sitename'] = $this->config->get('config', 'sitename');
		}

		$event->setNavArray($nav);
	}

	public function onDisplayItem(DisplayItemEvent $event): void
	{
		$item   = $event->getItemArray();
		$output = $event->getTemplateDataArray();
		$uid    = $this->userSession->getLocalUserId();

		// Add follow to the item menu
		$followThread = [];
		if (
			$uid
			&& in_array($item['uid'], [0, $uid])
			&& $item['gravity'] == Item::GRAVITY_PARENT
			&& !$item['self']
			&& !$item['mention']
		) {
			$followThread = [
				'menu'   => 'follow_thread',
				'title'  => $this->l10n->t('Turn on notifications for this post'),
				'action' => 'doFollowThread(' . $item['id'] . ');',
				'href'   => '#',
			];
		}
		$output['follow_thread'] = $followThread;

		$completeThread = [];
		if (
			$uid
			&& in_array($item['uid'], [0, $uid])
			&& $item['network'] == Protocol::ACTIVITYPUB
			&& $item['gravity'] == Item::GRAVITY_PARENT
			&& !$item['self']
		) {
			$completeThread = [
				'menu'   => 'complete_thread',
				'title'  => $this->l10n->t('Fetch more replies'),
				'action' => 'doCompleteThread(' . $item['uri-id'] . ');',
				'href'   => '#',
			];
		}
		$output['complete_thread'] = $completeThread;

		$event->setTemplateDataArray($output);
	}

	public function getSettingsContent(): string
	{
		$uid = $this->userSession->getLocalUserId();

		if (!$uid) {
			return '';
		}

		$values = [
			'scheme'       => frio_scheme_get_current_for_user($uid),
			'share_string' => '',
		];

		foreach (['scheme_accent', 'nav_bg', 'nav_icon_color', 'link_color', 'background_color', 'contentbg_transp', 'background_image', 'bg_image_option', 'always_open_compose', 'enable_advancedcomposer', 'show_nav_labels', 'show_action_labels'] as $field) {
			$values[$field] = $this->pConfig->get($uid, 'frio', $field, $this->config->get('frio', $field, self::DEFAULTS[$field] ?? null));
		}

		return $this->renderForm($values);
	}

	public function saveSettings(array $request): void
	{
		$uid = $this->userSession->getLocalUserId();

		if (!$uid) {
			return;
		}

		$previous_scheme = $this->pConfig->get($uid, 'frio', 'scheme');

		// The settings page names the button after the theme in use, which can be a child theme of frio
		if (!isset($request['frio-settings-submit']) && !isset($request[$this->appHelper->getCurrentTheme() . '-settings-submit'])) {
			return;
		}

		foreach (self::SETTINGS as $field) {
			if (isset($request['frio_' . $field])) {
				$this->pConfig->set($uid, 'frio', $field, $request['frio_' . $field]);
			}
		}

		$this->pConfig->set($uid, 'frio', 'css_modified', time());

		$current_scheme = $this->pConfig->get($uid, 'frio', 'scheme');

		if ($previous_scheme == $current_scheme) {
			return;
		}

		$icon_style = $this->pConfig->get($uid, 'accessibility', 'platform_icon_style');
		$dark       = in_array($current_scheme, ['dark', 'black']);
		$light      = in_array($current_scheme, ['light']);

		if ($dark && $icon_style == ContactSelector::SVG_BLACK) {
			$this->pConfig->set($uid, 'accessibility', 'platform_icon_style', ContactSelector::SVG_WHITE);
		} elseif ($dark && $icon_style == ContactSelector::SVG_COLOR_BLACK) {
			$this->pConfig->set($uid, 'accessibility', 'platform_icon_style', ContactSelector::SVG_COLOR_WHITE);
		} elseif ($light && $icon_style == ContactSelector::SVG_WHITE) {
			$this->pConfig->set($uid, 'accessibility', 'platform_icon_style', ContactSelector::SVG_BLACK);
		} elseif ($light && $icon_style == ContactSelector::SVG_COLOR_WHITE) {
			$this->pConfig->set($uid, 'accessibility', 'platform_icon_style', ContactSelector::SVG_COLOR_BLACK);
		}
	}

	public function getAdminSettingsContent(): string
	{
		if (!$this->userSession->getLocalUserId()) {
			return '';
		}

		$values = [
			'admin_theme_settings' => true,
			'scheme'               => frio_scheme_get_current(),
			'scheme_accent'        => $this->config->get('frio', 'scheme_accent') ?: FRIO_SCHEME_ACCENT_BLUE,
			'share_string'         => '',
		];

		foreach (['nav_bg', 'nav_icon_color', 'link_color', 'background_color', 'contentbg_transp', 'background_image', 'bg_image_option', 'login_bg_image', 'login_bg_color', 'always_open_compose', 'enable_advancedcomposer', 'show_nav_labels', 'show_action_labels'] as $field) {
			$values[$field] = $this->config->get('frio', $field, self::DEFAULTS[$field] ?? null);
		}

		return $this->renderForm($values);
	}

	public function saveAdminSettings(array $request): void
	{
		if (!$this->userSession->isSiteAdmin()) {
			return;
		}

		if (!isset($request['frio-settings-submit'])) {
			return;
		}

		foreach (self::SETTINGS as $field) {
			if (isset($request['frio_' . $field])) {
				$this->config->set('frio', $field, $request['frio_' . $field]);
			}
		}

		$this->config->set('frio', 'css_modified', time());
	}

	/**
	 * @param array<string, mixed> $arr
	 */
	private function renderForm(array $arr): string
	{
		$scheme_info = get_scheme_info($arr['scheme']);
		$disable     = $scheme_info['overwrites'];

		$background_image_help = '<strong>' . $this->l10n->t('Note') . ': </strong>' . $this->l10n->t('Ensure that the image has the correct permissions, allowing all users to view it.');

		$t   = Renderer::getMarkupTemplate('theme_settings.tpl');
		$ctx = [
			'$admin_theme_settings'   => $arr['admin_theme_settings'] ?? false,
			'$submit'                 => $this->l10n->t('Save settings'),
			'$title'                  => $this->l10n->t('Theme settings'),
			'$scheme'                 => ['frio_scheme', $this->l10n->t('Appearance'), $arr['scheme'], frio_scheme_get_list()],
			'$scheme_accent'          => !$scheme_info['accented'] ? '' : ['frio_scheme_accent', $this->l10n->t('Accent color'), $arr['scheme_accent']],
			'$share_string'           => $arr['scheme'] != FRIO_CUSTOM_SCHEME ? '' : ['frio_share_string', $this->l10n->t('Copy or paste theme settings'), $arr['share_string'], $this->l10n->t('You can copy this text to share your theme settings with others. Pasting here updates the theme settings below. Afterwards, if you want, click the save button below to use the new settings.'), false, false],
			'$nav_bg'                 => array_key_exists('nav_bg', $disable) ? '' : ['frio_nav_bg', $this->l10n->t('Navigation bar background color'), $arr['nav_bg'], '', false],
			'$nav_icon_color'         => array_key_exists('nav_icon_color', $disable) ? '' : ['frio_nav_icon_color', $this->l10n->t('Navigation bar icon color '), $arr['nav_icon_color'], '', false],
			'$link_color'             => array_key_exists('link_color', $disable) ? '' : ['frio_link_color', $this->l10n->t('Link color'), $arr['link_color'], '', false],
			'$background_color'       => array_key_exists('background_color', $disable) ? '' : ['frio_background_color', $this->l10n->t('Set the background color'), $arr['background_color'], '', false],
			'$contentbg_transp'       => array_key_exists('contentbg_transp', $disable) ? '' : ['frio_contentbg_transp', $this->l10n->t('Content background opacity'), $arr['contentbg_transp'] ?? 100, ''],
			'$background_image'       => array_key_exists('background_image', $disable) ? '' : ['frio_background_image', $this->l10n->t('Set the background image'), $arr['background_image'], $background_image_help, false],
			'$bg_image_options_title' => $this->l10n->t('Background image style'),
			'$bg_image_options'       => \Image::get_options($arr),

			'$always_open_compose'     => ['frio_always_open_compose', $this->l10n->t('Always open Compose page'), $arr['always_open_compose'], $this->l10n->t('If enabled, the button to make a new post always opens a dedicated page (the <a href="/compose">Compose page</a>) instead of a small window on top of the current page. When disabled, the "Compose page" can be accessed with a middle click on the button to make a new post, or via a button in the small window.')],
			'$enable_advancedcomposer' => ['frio_enable_advancedcomposer', $this->l10n->t('Enable Advanced Composer'), $arr['enable_advancedcomposer'], $this->l10n->t('When enabled, the Advanced Composer writing assistant will be available in the compose view.')],
			'$show_nav_labels'         => ['frio_show_nav_labels', $this->l10n->t('Show Navbar Button Labels'), $arr['show_nav_labels'], $this->l10n->t('Shows or hides the button labels under the main navigation bar buttons.')],
			'$show_action_labels'      => ['frio_show_action_labels', $this->l10n->t('Show Action Button Labels'), $arr['show_action_labels'], $this->l10n->t('Shows or hides the button labels under posts and replies.')],
		];

		if (array_key_exists('login_bg_image', $arr) && !array_key_exists('login_bg_image', $disable)) {
			$ctx['$login_bg_image'] = ['frio_login_bg_image', $this->l10n->t('Login page background image'), $arr['login_bg_image'], $background_image_help, false];
		}

		if (array_key_exists('login_bg_color', $arr) && !array_key_exists('login_bg_color', $disable)) {
			$ctx['$login_bg_color'] = ['frio_login_bg_color', $this->l10n->t('Login page background color'), $arr['login_bg_color'], $this->l10n->t('Leave background image and color empty to use theme defaults.'), false];
		}

		return Renderer::replaceMacros($t, $ctx);
	}
}
