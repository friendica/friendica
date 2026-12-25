<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Content;

use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Router;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Base\Event\AppMenuEvent;
use Friendica\Base\Event\NavInfoEvent;
use Friendica\Base\Event\PageHeaderEvent;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\User;
use Friendica\Delivery\Module\Conversation\Community;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Feature\Auth\OpenWebAuth;
use Psr\EventDispatcher\EventDispatcherInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\MethodNotAllowedException;
use Friendica\Base\Network\HTTPException\ServiceUnavailableException;

class Nav
{
	private static $selected = [
		'global'        => null,
		'community'     => null,
		'groups'        => null,
		'videos'        => null,
		'feeds'         => null,
		'channel'       => null,
		'network'       => null,
		'profiles'      => null,
		'introductions' => null,
		'notifications' => null,
		'messages'      => null,
		'directory'     => null,
		'settings'      => null,
		'contacts'      => null,
		'delegation'    => null,
		'calendar'      => null,
		'register'      => null,
	];

	/**
	 * An array of HTML links provided by addons providing a module via the app_menu hook
	 *
	 * @var array|null
	 */
	private $appMenu = null;

	public function __construct(private readonly BaseURL $baseUrl, private readonly L10n $l10n, private readonly IHandleUserSessions $session, private readonly Database $database, private readonly IManageConfigValues $config, private readonly Router $router, private readonly EventDispatcherInterface $eventDispatcher) {}

	/**
	 * Set a menu item in navbar as selected
	 *
	 * @param string $item
	 */
	public static function setSelected(string $item)
	{
		self::$selected[$item] = 'selected';
	}

	/**
	 * Build page header and site navigation bars
	 *
	 * @return string
	 * @throws InternalServerErrorException
	 * @throws MethodNotAllowedException
	 * @throws ServiceUnavailableException
	 */
	public function getHtml(): string
	{
		// Placeholder div for popup panel
		$nav = '<div id="panel" style="display: none;"></div>';

		$nav_info = $this->getInfo();

		// NOTE: Frio does not use this link.
		if ($this->session->getLocalUserNickname()) {
			$profile_link = 'profile/' . $this->session->getLocalUserNickname() . '/conversations';
		} else {
			$profile_link = false;
		}

		$tpl = Renderer::getMarkupTemplate('nav.tpl');

		$nav .= Renderer::replaceMacros($tpl, [
			'$sitelocation'         => $nav_info['sitelocation'],
			'$nav'                  => $nav_info['nav'],
			'$banner'               => $nav_info['banner'],
			'$emptynotifications'   => $this->l10n->t('Nothing new here'),
			'$loadingnotifications' => $this->l10n->t('Loading...'),
			'$userinfo'             => $nav_info['userinfo'],
			'$profile_link'         => $profile_link,
			'$profile_link_title'   => $this->l10n->t('My Profile'),
			'$nickname'             => $this->session->getLocalUserNickname(),
			'$sel'                  => self::$selected,
			'$apps'                 => $this->getAppMenu(),
			'$home'                 => $this->l10n->t('Home'),
			'$skip'                 => $this->l10n->t('Skip to main content'),
			'$clear_notifs'         => $this->l10n->t('Clear notifications'),
			'$search_placeholder'   => $this->l10n->t('Search: @name, !group, #tags, content'),
		]);

		$nav = $this->eventDispatcher->dispatch(new PageHeaderEvent($nav))->getHtml();

		return $nav;
	}

	/**
	 * Returns the addon app menu
	 *
	 * @return array
	 * @throws InternalServerErrorException
	 */
	public function getAppMenu(): array
	{
		$this->appMenu ??= $this->populateAppMenu();

		return $this->appMenu;
	}

	/**
	 * Returns menus for apps that require one
	 *
	 * @return array
	 * @throws InternalServerErrorException
	 */
	private function populateAppMenu(): array
	{
		$appMenu = [];

		//Don't populate apps_menu if apps are private
		if (
			$this->session->getLocalUserId()
			|| !$this->config->get('config', 'private_addons', false)
		) {
			$event = $this->eventDispatcher->dispatch(
				new AppMenuEvent($appMenu),
			);

			$appMenu = $event->getAppMenuArray();
		}

		return $appMenu;
	}

	/**
	 * Prepares a list of navigation links
	 *
	 * @return array Navigation links
	 *    string 'sitelocation' => The webbie (username@site.com)
	 *    array 'nav' => Array of links used in the nav menu
	 *    string 'banner' => Formatted html link with banner image
	 *    array 'userinfo' => Array of user information (name, icon)
	 * @throws InternalServerErrorException
	 * @throws MethodNotAllowedException
	 */
	private function getInfo(): array
	{
		/*
		 * Our network is distributed, and as you visit friends some
		 * sites look exactly the same - it isn't always easy to know where you are.
		 * Display the current site location as a navigation aid.
		 */

		$myident = !empty($this->session->getLocalUserNickname()) ? $this->session->getLocalUserNickname() . '@' : '';

		$sitelocation = $myident . substr($this->baseUrl, strpos($this->baseUrl, '//') + 2);

		$nav = [
			'admin'         => null,
			'moderation'    => null,
			'apps'          => null,
			'community'     => null,
			'groups'        => null,
			'videos'        => null,
			'feeds'         => null,
			'channel'       => null,
			'calendar'      => null,
			'login'         => null,
			'logout'        => null,
			'messages'      => null,
			'network'       => null,
			'notifications' => null,
			'remote'        => null,
			'search'        => null,
			'usermenu'      => [],
		];

		// Display login or logout
		$userinfo = null;

		// nav links: array of array('href', 'text', 'extra css classes', 'title')
		if ($this->session->isAuthenticated()) {
			$nav['logout'] = ['logout', $this->l10n->t('Sign out'), '', $this->l10n->t('End this session')];
		} else {
			$nav['login'] = ['login', $this->l10n->t('Sign in'), ($this->router->getModuleClass() == Login::class ? 'selected' : ''), $this->l10n->t('Sign in')];
		}

		if ($this->session->isAuthenticated()) {
			// user menu
			$nav['usermenu'][] = ['profile/' . $this->session->getLocalUserNickname() . '/photos', $this->l10n->t('Photos'), '', $this->l10n->t('My photos'), 'ri-image-line'];
			$nav['usermenu'][] = ['settings/attachments', $this->l10n->t('Files'), '', $this->l10n->t('My uploaded files'), 'ri-file-line'];
			$nav['usermenu'][] = ['notes/', $this->l10n->t('Personal notes'), '', $this->l10n->t('Only you can see these'), 'ri-sticky-note-line'];

			// user info
			$contact  = $this->database->selectFirst('contact', ['id', 'url', 'avatar', 'micro', 'name', 'nick', 'baseurl', 'updated'], ['uid' => $this->session->getLocalUserId(), 'self' => true]);
			$userinfo = [
				'icon' => Contact::getMicro($contact),
				'name' => $contact['name'],
				'link' => ['profile/' . $this->session->getLocalUserNickname() . '/conversations', $this->l10n->t('Profile'), '', $this->l10n->t('My profile')],
			];
		}

		if (\Friendica\Delivery\Module\Register::getPolicy() === \Friendica\Delivery\Module\Register::OPEN && !$this->session->isAuthenticated()) {
			$nav['register'] = ['register', $this->l10n->t('Register'), '', $this->l10n->t('Create an account')];
		}

		$help_url = 'help';

		if (!$this->config->get('system', 'hide_help')) {
			$nav['help'] = [$help_url, $this->l10n->t('Help'), '', $this->l10n->t('Help and documentation')];
		}

		if (count($this->getAppMenu()) > 0) {
			$nav['apps'] = ['apps', $this->l10n->t('Apps'), '', $this->l10n->t('Addon applications, utilities, games')];
		}

		if ($this->session->getLocalUserId() || !$this->config->get('system', 'local_search')) {
			$nav['search'] = ['search', $this->l10n->t('Search'), '', $this->l10n->t('Search site content')];

			$nav['searchoption'] = [
				$this->l10n->t('Full Text'),
				$this->l10n->t('Tags'),
				$this->l10n->t('Contacts'),
			];

			if ($this->config->get('system', 'poco_local_search')) {
				$nav['searchoption'][] = $this->l10n->t('Groups');
			}
		}

		$gdirpath = 'directory';
		if ($this->config->get('system', 'singleuser') && $this->config->get('system', 'directory')) {
			$gdirpath = OpenWebAuth::getZrlUrl($this->config->get('system', 'directory'), true);
		}

		if (Feature::isEnabled($this->session->getLocalUserId(), Feature::COMMUNITY) && (($this->session->getLocalUserId() || $this->config->get('system', 'community_page_style') != Community::DISABLED_VISITOR)
			&& !($this->config->get('system', 'community_page_style') == Community::DISABLED))) {
			$nav['community'] = ['community', $this->l10n->t('Community'), '', $this->l10n->t('Community')];
		}

		if ($this->session->getLocalUserId()) {
			$nav['calendar'] = ['calendar', $this->l10n->t('Calendar'), '', $this->l10n->t('Calendar')];
		}

		$nav['directory'] = [$gdirpath, $this->l10n->t('Directory'), '', $this->l10n->t('People directory')];

		$nav['about'] = ['friendica', $this->l10n->t('Information'), '', $this->l10n->t('Information about this friendica instance')];

		if ($this->config->get('system', 'tosdisplay')) {
			$nav['tos'] = ['tos', $this->l10n->t('Terms of Service'), '', $this->l10n->t('Terms of Service of this Friendica instance')];
		}

		// The following nav links are only show to logged-in users
		if ($this->session->getLocalUserNickname()) {
			$nav['network'] = ['network', $this->l10n->t('Home'), '', $this->l10n->t('Home')];

			// Don't show groups and notifications for public communities
			if ($this->session->get('page_flags', '') != User::PAGE_FLAGS_COMMUNITY) {
				$nav['groups']                  = ['groups', $this->l10n->t('Groups'), '', $this->l10n->t('Overview of your groups')];
				$nav['videos']                  = ['videos', $this->l10n->t('Videos'), '', $this->l10n->t('Videos of your subscribed channels')];
				$nav['feeds']                   = ['feeds', $this->l10n->t('Feeds'), '', $this->l10n->t('Posts of your subscribed feeds')];
				$nav['introductions']           = ['notifications/intros', $this->l10n->t('Introductions'), '', $this->l10n->t('Friend Requests')];
				$nav['notifications']           = ['notifications', $this->l10n->t('Notifications'), '', $this->l10n->t('Notifications')];
				$nav['notifications']['all']    = ['notifications/stream', $this->l10n->t('View all'), '', ''];
				$nav['notifications']['mark']   = ['', $this->l10n->t('Mark as read'), '', $this->l10n->t('Mark all system notifications as seen')];
				$nav['notifications']['pause']  = ['', $this->l10n->t('Pause live updates'), '', $this->l10n->t('Pause live updates until you turn this back on')];
				$nav['notifications']['resume'] = ['', $this->l10n->t('Live updates paused'), '', $this->l10n->t('Click to resume live updates')];
			}

			$nav['messages']           = ['message', $this->l10n->t('Messages'), '', $this->l10n->t('Private mail')];
			$nav['messages']['inbox']  = ['message', $this->l10n->t('Inbox'), '', $this->l10n->t('Inbox')];
			$nav['messages']['outbox'] = ['message/sent', $this->l10n->t('Outbox'), '', $this->l10n->t('Outbox')];
			$nav['messages']['new']    = ['message/new', $this->l10n->t('New Message'), '', $this->l10n->t('New Message')];

			$nav_accounts_description = $this->l10n->t('Manage other accounts, including groups and pages');
			if (User::hasIdentities($this->session->getSubManagedUserId() ?: $this->session->getLocalUserId())) {
				$nav_accounts_name = $this->l10n->t('Switch Accounts');
				$nav['delegation'] = ['delegation', $nav_accounts_name, '', $nav_accounts_description, 'switch'];
			} else {
				$nav_accounts_name = $this->l10n->t('Add Account');
				$nav['delegation'] = ['settings/delegation', $nav_accounts_name, '', $nav_accounts_description, 'add'];
			}

			if (!$this->session->getSubManagedUserId()) {
				$nav['settings'] = ['settings', $this->l10n->t('Settings'), '', $this->l10n->t('Account settings')];
			}

			$nav['contacts'] = ['contact', $this->l10n->t('Contacts'), '', $this->l10n->t('Manage/edit friends and contacts')];
		}

		// Show the link to the admin configuration page if user is admin
		if ($this->session->isSiteAdmin()) {
			$nav['admin'] = ['admin/', $this->l10n->t('Admin'), '', $this->l10n->t('Site setup and configuration')];
		}
		// Show the link to the moderation page if user is a moderator
		if ($this->session->isModerator()) {
			$nav['moderation'] = ['moderation/', $this->l10n->t('Moderation'), '', $this->l10n->t('Content and user moderation')];
		}

		$nav['navigation'] = ['navigation/', $this->l10n->t('Navigation'), '', $this->l10n->t('Site map')];

		// Provide a banner/logo/whatever
		// NOTE: Frio does not use this.
		$banner = $this->config->get('system', 'banner');
		$banner ??= '<a href="https://friendi.ca"><img id="logo-img" width="32" height="32" src="images/friendica.svg" alt="logo" /></a><span id="logo-text"><a href="https://friendi.ca">Friendica</a></span>';

		$event = $this->eventDispatcher->dispatch(
			new NavInfoEvent($banner, $nav, $sitelocation, $userinfo),
		);

		return [
			'banner'       => $event->getBanner(),
			'nav'          => $event->getNavArray(),
			'sitelocation' => $event->getSitelocation(),
			'userinfo'     => $event->getUserinfoArray(),
		];
	}
}
