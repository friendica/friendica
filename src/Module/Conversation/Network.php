<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Conversation;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Mode;
use Friendica\App\Page;
use Friendica\AppHelper;
use Friendica\Content\BoundariesPager;
use Friendica\Content\Conversation\ConversationRenderer;
use Friendica\Content\Conversation\LanguageCondition;
use Friendica\Content\Conversation\StatusEditor;
use Friendica\Content\Conversation\Entity\Channel;
use Friendica\Content\Conversation\Entity\Network as NetworkEntity;
use Friendica\Content\Conversation\Factory\Timeline as TimelineFactory;
use Friendica\Content\Conversation\Factory\Activity as ActivityFactory;
use Friendica\Content\Conversation\Repository\UserDefinedChannel;
use Friendica\Content\Conversation\Factory\Channel as ChannelFactory;
use Friendica\Content\Conversation\Factory\UserDefinedChannel as UserDefinedChannelFactory;
use Friendica\Content\Conversation\Factory\Community as CommunityFactory;
use Friendica\Content\Conversation\Factory\Network as NetworkFactory;
use Friendica\Content\Feature;
use Friendica\Content\GroupManager;
use Friendica\Content\PagesManager;
use Friendica\Content\Nav;
use Friendica\Content\Widget;
use Friendica\Content\Text\HTML;
use Friendica\Content\Widget\SidebarMenu;
use Friendica\Content\Widget\TrendingTags;
use Friendica\Core\ACL;
use Friendica\Core\Cache\Capability\ICanCache;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\L10n;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\DBA;
use Friendica\Database\Database;
use Friendica\Event\NetworkContentStartEvent;
use Friendica\Event\NetworkContentTabsEvent;
use Friendica\Model\Contact;
use Friendica\Model\Circle;
use Friendica\Model\Profile;
use Friendica\Module\Response;
use Friendica\Module\Deck;
use Friendica\Module\Security\Login;
use Friendica\Network\HTTPException;
use Friendica\Navigation\SystemMessages;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

class Network extends Timeline
{
	/** @var int */
	protected $circleId;
	/** @var string */
	protected $dateFrom;
	/** @var string */
	protected $dateTo;
	/** @var bool */
	protected $star;
	/** @var bool */
	protected $mention;

	/** @var AppHelper */
	protected $appHelper;
	/** @var ICanCache */
	protected $cache;
	/** @var IManageConfigValues The config */
	protected $config;
	/** @var SystemMessages */
	protected $systemMessages;
	/** @var Page */
	protected $page;
	/** @var SidebarMenu */
	protected $sidebarMenu;
	/** @var ConversationRenderer */
	protected $conversationRenderer;
	/** @var StatusEditor */
	protected $statusEditor;
	/** @var IManagePersonalConfigValues */
	protected $pConfig;
	/** @var Database */
	protected $database;
	/** @var TimelineFactory */
	protected $timeline;
	/** @var ChannelFactory */
	protected $channel;
	/** @var UserDefinedChannelFactory */
	protected $userDefinedChannel;
	/** @var CommunityFactory */
	protected $community;
	/** @var NetworkFactory */
	protected $networkFactory;

	public function __construct(
		UserDefinedChannelFactory $userDefinedChannel,
		NetworkFactory $network,
		CommunityFactory $community,
		ChannelFactory $channelFactory,
		UserDefinedChannel $channel,
		AppHelper $appHelper,
		private readonly EventDispatcherInterface $eventDispatcher,
		TimelineFactory $timeline,
		SystemMessages $systemMessages,
		Mode $mode,
		ConversationRenderer $conversationRenderer,
		StatusEditor $statusEditor,
		private readonly GroupManager $groupManager,
		private readonly PagesManager $pagesManager,
		Page $page,
		SidebarMenu $sidebarMenu,
		IHandleUserSessions $session,
		Database $database,
		IManagePersonalConfigValues $pConfig,
		IManageConfigValues $config,
		ICanCache $cache,
		ActivityFactory $ActivityFactory,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct(
			$channel,
			$mode,
			$session,
			$database,
			$pConfig,
			$config,
			$cache,
			$ActivityFactory,
			$l10n,
			$baseUrl,
			$args,
			$logger,
			$profiler,
			$response,
			$server,
			$parameters,
		);

		$this->appHelper            = $appHelper;
		$this->timeline             = $timeline;
		$this->systemMessages       = $systemMessages;
		$this->conversationRenderer = $conversationRenderer;
		$this->statusEditor         = $statusEditor;
		$this->page                 = $page;
		$this->sidebarMenu          = $sidebarMenu;
		$this->channel              = $channelFactory;
		$this->community            = $community;
		$this->networkFactory       = $network;
		$this->userDefinedChannel   = $userDefinedChannel;
	}

	protected function content(array $request = []): string
	{
		if (!$this->session->getLocalUserId()) {
			return Login::form();
		}

		$this->parseRequest($request);

		$module = 'network';

		$this->eventDispatcher->dispatch(
			new NetworkContentStartEvent($this->args->getQueryString()),
		);

		$o           = '';
		$widgetorder = json_decode((string) $this->pConfig->get($this->session->getLocalUserId(), 'feature', 'widgetorder')) ?: [];

		// Widgets that are missing in the stored order were added after the user had saved it
		$widgetorder = array_unique(array_merge($widgetorder, [
			Feature::CIRCLES,
			Feature::GROUPS,
			Feature::PAGES,
			Feature::ARCHIVE,
			Feature::NETWORKS,
			Feature::ACCOUNTS,
			Feature::CHANNELS,
			Feature::SEARCHES,
			Feature::FOLDERS,
			Feature::NOSHARER,
			Feature::TRENDING_TAGS,
			Feature::DECK,
		]));

		$this->page['aside'] .= $this->sidebarMenu->getHTML($this->session->getLocalUserId(), $this->circleId ? Widget\SidebarMenu::CIRCLES : Widget\SidebarMenu::HOME);

		if ($this->circleId && $this->sidebarMenu->isActive($this->session->getLocalUserId())) {
			$widgetorder = [];
		}

		foreach ($widgetorder as $widget) {
			if (Feature::isEnabled($this->session->getLocalUserId(), $widget) && !$this->sidebarMenu->replaces($this->session->getLocalUserId(), $widget)) {
				switch ($widget) {
					case Feature::CIRCLES:
						$this->page['aside'] .= Circle::sidebarWidget($module, $module . '/circle', 'standard', $this->circleId);
						break;
					case Feature::GROUPS:
						$this->page['aside'] .= $this->groupManager->widget($this->session->getLocalUserId());
						break;
					case Feature::PAGES:
						$this->page['aside'] .= $this->pagesManager->widget($this->session->getLocalUserId());
						break;
					case Feature::ARCHIVE:
						$this->page['aside'] .= Widget::postedByYear($module . '/archive', $this->session->getLocalUserId(), false);
						break;
					case Feature::NETWORKS:
						$this->page['aside'] .= Widget::networks($module, $this->network);
						break;
					case Feature::ACCOUNTS:
						$this->page['aside'] .= Widget::accountTypes($module, $this->accountTypeString);
						break;
					case Feature::CHANNELS:
						$this->page['aside'] .= Widget::channels($module, $this->selectedTab, $this->session->getLocalUserId());
						break;
					case Feature::SEARCHES:
						$this->page['aside'] .= Widget\SavedSearches::getHTML($this->args->getQueryString());
						break;
					case Feature::FOLDERS:
						$this->page['aside'] .= Widget::fileAs('filed', '');
						break;
					case Feature::TRENDING_TAGS:
						$this->page['aside'] .= TrendingTags::getHTML($this->selectedTab);
						break;
					case Feature::NOSHARER:
						if (($this->channel->isTimeline($this->selectedTab) || $this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId()))
							&& !in_array($this->selectedTab, [Channel::FOLLOWERS, Channel::FORYOU, Channel::DISCOVER])) {
							$this->page['aside'] .= $this->getNoSharerWidget('network');
						}
						break;
					case Feature::DECK:
						if (Deck::isAvailable($this->appHelper)) {
							$this->page['aside'] .= Renderer::replaceMacros(Renderer::getMarkupTemplate('widget/deck_link.tpl'), [
								'$label'       => $this->l10n->t('Deck'),
								'$description' => $this->l10n->t('Show several timelines side by side'),
							]);
						}
						break;
				}
			}
		}

		$this->page['aside'] .= Renderer::replaceMacros(Renderer::getMarkupTemplate('network_sidebar_configure.tpl'), [
			'$description'    => $this->l10n->t('Configure these sections'),
			'$sr_description' => $this->l10n->t('Configure network widgets'),
		]);

		if (!$this->raw) {
			$o .= $this->getTabsHTML();

			Nav::setSelected($this->args->get(0));

			$default_permissions = [];
			if ($this->circleId) {
				$default_permissions['allow_gid'] = [$this->circleId];
			}

			$allowedCids = [];
			if ($this->network) {
				$condition = [
					'uid'     => $this->session->getLocalUserId(),
					'network' => $this->network,
					'self'    => false,
					'blocked' => false,
					'pending' => false,
					'archive' => false,
					'rel'     => [Contact::SHARING, Contact::FRIEND],
				];
				$contactStmt = $this->database->select('contact', ['id'], $condition);
				while ($contact = $this->database->fetch($contactStmt)) {
					$allowedCids[] = (int) $contact['id'];
				}
				$this->database->close($contactStmt);
			}

			if (count($allowedCids)) {
				$default_permissions['allow_cid'] = $allowedCids;
			}

			$x = [
				'lockstate' => $this->circleId || $this->network || ACL::getLockstateForUserId($this->session->getLocalUserId()) ? 'lock' : 'unlock',
				'acl'       => ACL::getFullSelectorHTML($this->page, $this->session->getLocalUserId(), true, $default_permissions),
				'bang'      => (($this->circleId || $this->network) ? '!' : ''),
				'content'   => '',
			];

			$o .= $this->statusEditor->renderEditor($x);

			if ($this->circleId) {
				$circle = $this->database->selectFirst('group', ['name'], ['id' => $this->circleId, 'uid' => $this->session->getLocalUserId()]);
				if (!$this->database->isResult($circle)) {
					$this->systemMessages->addNotice($this->l10n->t('No such circle'));
				}

				$o = Renderer::replaceMacros(Renderer::getMarkupTemplate('section_title.tpl'), [
					'$title' => $this->l10n->t('Circle: %s', $circle['name']),
				]) . $o;
			} elseif (Profile::shouldDisplayEventList($this->session->getLocalUserId(), $this->mode)) {
				$o .= Profile::getBirthdays($this->session->getLocalUserId());
				$o .= Profile::getEventsReminderHTML($this->session->getLocalUserId(), $this->session->getPublicContactId());
			}
		}

		try {
			if ($this->channel->isTimeline($this->selectedTab) || $this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId())) {
				$items = $this->getChannelItems($request, $this->session->getLocalUserId());
			} elseif ($this->community->isTimeline($this->selectedTab)) {
				$items = $this->getCommunityItems();
			} else {
				$items = $this->getItems();
			}

			$o .= $this->conversationRenderer->renderThreaded($items, ConversationRenderer::MODE_NETWORK, $this->raw, $this->getOrder(), $this->session->getLocalUserId(), $request);
		} catch (\Exception $e) {
			$this->logger->error('Exception when fetching items', ['code' => $e->getCode(), 'message' => $e->getMessage()]);
			$o .= $this->l10n->t('Error %d (%s) while fetching the timeline.', $e->getCode(), $e->getMessage());
			$items = [];
		}

		if ($this->pConfig->get($this->session->getLocalUserId(), 'system', 'infinite_scroll', true)) {
			$o .= HTML::scrollLoader($request);
		} else {
			$pager = new BoundariesPager(
				$this->l10n,
				$this->args->getQueryString(),
				$items[array_key_first($items)][$this->order] ?? null,
				$items[array_key_last($items)][$this->order]  ?? null,
				$this->itemsPerPage,
			);

			$o .= $pager->renderMinimal(count($items));
		}

		return $o;
	}

	protected function getOrder(): string
	{
		if ($this->order === 'received') {
			return '`received`';
		} elseif ($this->order === 'created') {
			return '`created`';
		} else {
			return '`commented`';
		}
	}

	/**
	 * Get the network tabs menu
	 *
	 * @return string Html of the network tabs
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private function getTabsHTML()
	{
		$tabs = $this->getTabArray($this->networkFactory->getTimelines($this->args->getCommand()), 'network');

		$network_timelines = $this->pConfig->get($this->session->getLocalUserId(), 'system', 'network_timelines', []);
		if (!empty($network_timelines)) {
			$tabs = array_merge($tabs, $this->getTabArray($this->channel->getTimelines($this->session->getLocalUserId()), 'network', 'channel'));
			$tabs = array_merge($tabs, $this->getTabArray($this->channelRepository->selectByUid($this->session->getLocalUserId()), 'network', 'channel'));
			$tabs = array_merge($tabs, $this->getTabArray($this->community->getTimelines(true), 'network', 'channel'));
		}

		$menu_tab_order = json_decode((string) $this->pConfig->get($this->session->getLocalUserId(), 'system', 'menu_timeline_order'));
		if (!empty($menu_tab_order)) {
			$tmp = [];
			foreach ($menu_tab_order as $order) {
				foreach ($tabs as $key => $val) {
					if ($key == $order || $order == $val['code']) {
						$tmp[$key] = $val;
					}
				}
			}
			$tabs = $tmp;
		}

		$event = $this->eventDispatcher->dispatch(new NetworkContentTabsEvent($tabs));

		$tabs = $event->getTabs();

		if (!empty($network_timelines)) {
			$tabs = [];

			foreach ($event->getTabs() as $tab) {
				if (in_array($tab['code'], $network_timelines)) {
					$tabs[] = $tab;
				}
			}
		}

		$tpl = Renderer::getMarkupTemplate('common_tabs.tpl');

		return Renderer::replaceMacros($tpl, ['$tabs' => $tabs, '$more' => $this->l10n->t('More')]);
	}

	protected function parseRequest(array $request)
	{
		parent::parseRequest($request);

		$this->circleId = (int) ($this->parameters['circle_id'] ?? 0);

		if (!$this->selectedTab) {
			$this->selectedTab = $this->getTimelineOrderBySession();
		} elseif (!$this->networkFactory->isTimeline($this->selectedTab) && !$this->channel->isTimeline($this->selectedTab) && !$this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId()) && !$this->community->isTimeline($this->selectedTab)) {
			throw new HTTPException\BadRequestException($this->l10n->t('Network feed not available.'));
		}

		if (($this->network || $this->circleId) && ($this->channel->isTimeline($this->selectedTab) || $this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId()) || $this->community->isTimeline($this->selectedTab))) {
			$this->selectedTab = NetworkEntity::RECEIVED;
		}

		if (!empty($request['star'])) {
			$this->selectedTab = NetworkEntity::STAR;
			$this->star        = true;
		} else {
			$this->star = $this->selectedTab == NetworkEntity::STAR;
		}

		if (!empty($request['mention'])) {
			$this->selectedTab = NetworkEntity::MENTION;
			$this->mention     = true;
		} else {
			$this->mention = $this->selectedTab == NetworkEntity::MENTION;
		}

		if (!empty($request['order'])) {
			$this->selectedTab = $request['order'];
			$this->order       = $request['order'];
			$this->star        = false;
			$this->mention     = false;
		} elseif (in_array($this->selectedTab, [NetworkEntity::RECEIVED, NetworkEntity::STAR]) || $this->community->isTimeline($this->selectedTab)) {
			$this->order = 'received';
		} elseif (($this->selectedTab == NetworkEntity::CREATED) || $this->channel->isTimeline($this->selectedTab) || $this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId())) {
			$this->order = 'created';
		} else {
			$this->order = 'commented';
		}

		// Upon updates in the background and order by last comment we order by received date,
		// since otherwise the feed will optically jump, when some already visible thread has been updated.
		if ($this->update && ($this->selectedTab == NetworkEntity::COMMENTED)) {
			$this->order = 'received';

			$request['last_received']  = $request['last_commented']  ?? null;
			$request['first_received'] = $request['first_commented'] ?? null;
		}

		// Prohibit combined usage of "star" and "mention"
		if ($this->selectedTab == NetworkEntity::STAR) {
			$this->mention = false;
		} elseif ($this->selectedTab == NetworkEntity::MENTION) {
			$this->star = false;
		}

		// The columns of the deck must not overwrite what the single view remembers
		$isColumn = ($request['mode'] ?? '') === 'column' || !empty($request['column']);

		if (!$isColumn) {
			$this->session->set('network-tab', $this->selectedTab);
			$this->pConfig->set($this->session->getLocalUserId(), 'network.view', 'selected_tab', $this->selectedTab);
		}

		$this->network = $request['nets'] ?? '';

		$this->dateFrom = $this->parameters['from'] ?? '';
		$this->dateTo   = $this->parameters['to']   ?? '';

		$this->setMaxMinByOrder($request);

		if (!$isColumn && is_null($this->maxId) && !is_null($this->minId)) {
			$this->session->set('network-request', $request);
			$this->pConfig->set($this->session->getLocalUserId(), 'network.view', 'request', $request);
		}
	}

	protected function setPing(bool $ping)
	{
		$this->ping = $ping;
	}

	protected function getItems()
	{
		$timelineCondition = [];
		$commonCondition   = ['uid' => $this->session->getLocalUserId()];

		if (!is_null($this->accountType)) {
			$commonCondition['contact-type'] = $this->accountType;
		}

		if ($this->star) {
			$timelineCondition['starred'] = true;
		}
		if ($this->mention) {
			$timelineCondition['mention'] = true;
		}

		$timelinelanguages = $this->pConfig->get($this->session->getLocalUserId(), 'system', 'filter_timeline_language', false)
			? $this->pConfig->get($this->session->getLocalUserId(), 'system', 'timeline_languages') ?? []
			: [];
		$languageCondition = new LanguageCondition();
		if ($timelinelanguages) {
			$timelineCondition = DBA::mergeConditions($timelineCondition, $languageCondition->getTimelineCondition($timelinelanguages));
		}

		if ($this->network) {
			$commonCondition['network'] = $this->network;
		}

		if ($this->dateFrom) {
			$commonCondition = DBA::mergeConditions($commonCondition, ["`received` <= ? ", DateTimeFormat::convert($this->dateFrom, 'UTC', $this->appHelper->getTimeZone())]);
		}
		if ($this->dateTo) {
			$commonCondition = DBA::mergeConditions($commonCondition, ["`received` >= ? ", DateTimeFormat::convert($this->dateTo, 'UTC', $this->appHelper->getTimeZone())]);
		}

		if ($this->circleId) {
			$commonCondition = DBA::mergeConditions($commonCondition, ["`contact-id` IN (SELECT `contact-id` FROM `group_member` WHERE `gid` = ?)", $this->circleId]);
		}

		// Currently only the order modes "received" and "commented" are in use
		if (!empty($this->itemUriId)) {
			$commonCondition = DBA::mergeConditions($commonCondition, ['uri-id' => $this->itemUriId]);
		} else {
			if (isset($this->maxId)) {
				switch ($this->order) {
					case 'received':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`received` < ?", $this->maxId]);
						break;
					case 'commented':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`commented` < ?", $this->maxId]);
						break;
					case 'created':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`created` < ?", $this->maxId]);
						break;
					case 'uriid':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`uri-id` < ?", $this->maxId]);
						break;
				}
			}

			if (isset($this->minId)) {
				switch ($this->order) {
					case 'received':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`received` > ?", $this->minId]);
						break;
					case 'commented':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`commented` > ?", $this->minId]);
						break;
					case 'created':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`created` > ?", $this->minId]);
						break;
					case 'uriid':
						$commonCondition = DBA::mergeConditions($commonCondition, ["`uri-id` > ?", $this->minId]);
						break;
				}
			}
		}

		$params = ['limit' => $this->itemsPerPage];

		if (isset($this->minId) && !isset($this->maxId)) {
			// min_id quirk: querying in reverse order with min_id gets the most recent rows, regardless of how close
			// they are to min_id. We change the query ordering to get the expected data, and we need to reverse the
			// order of the results.
			$params['order'] = [$this->order => false];
		} else {
			$params['order'] = [$this->order => true];
		}

		$filterchannels = $this->pConfig->get($this->session->getLocalUserId(), 'channel', 'filter_channels') ?? [];
		if ($filterchannels) {
			$query           = "`uri-id` NOT IN (SELECT `uri-id` FROM `channel-post-view` WHERE `uid` = ? AND `channel` IN (" . substr(str_repeat('?, ', count($filterchannels)), 0, -2) . "))";
			$commonCondition = DBA::mergeConditions($commonCondition, array_merge([$query], [$this->session->getLocalUserId()], $filterchannels));
		}

		$fields    = ['uri-id', 'created', 'received', 'commented', 'channel', 'contact-id'];
		$condition = DBA::mergeConditions($timelineCondition, $commonCondition);
		$timeline  = $this->database->getSQL($this->circleId ? 'network-thread-circle-view' : 'network-thread-view', $fields, $condition, $params);
		array_shift($condition);
		$sql = '(' . $timeline . ')';

		$systemchannels = [];
		$userchannels   = [];

		if (!$this->mention && !$this->star) {
			foreach ($this->pConfig->get($this->session->getLocalUserId(), 'channel', 'timeline_channels') ?? [] as $channel) {
				if (is_numeric($channel)) {
					$userchannels[] = (int) $channel;
				} else {
					$systemchannels[] = $channel;
				}
			}
		}

		if ($systemchannels) {
			$channel_condition = DBA::mergeConditions(['channel' => $systemchannels, 'in-timeline' => false] + $languageCondition->getChannelCondition($timelinelanguages), $commonCondition);
			$sql .= ' UNION ALL (' . $this->database->getSQL('system-channel-post-view', $fields, $channel_condition, $params) . ')';
			array_shift($channel_condition);
			$condition = array_merge($condition, $channel_condition);
		}

		if ($userchannels) {
			$channel_condition = DBA::mergeConditions(['channel' => $userchannels, 'in-timeline' => false] + $languageCondition->getChannelCondition($timelinelanguages), $commonCondition);
			$sql .= ' UNION ALL (' . $this->database->getSQL('channel-post-view', $fields, $channel_condition, $params) . ')';
			array_shift($channel_condition);
			$condition = array_merge($condition, $channel_condition);
		}

		if ($systemchannels || $userchannels) {
			$sql .= $this->database->buildParameter($params);
		}

		$result = $this->database->p($sql, $condition);
		$items  = $this->database->toArray($result);

		// min_id quirk, continued
		if (isset($this->minId) && !isset($this->maxId)) {
			$items = array_reverse($items);
		}

		// Avoid duplicates
		$posts = [];
		foreach ($items as $item) {
			$posts[$item['uri-id']] = $item;
		}
		$items = $posts;

		if ($this->ping || !$this->database->isResult($items)) {
			return $items;
		}

		$this->setItemsSeenForUser($this->session->getLocalUserId());

		return $items;
	}

	/**
	 * Returns the selected network tab of the currently logged-in user
	 *
	 * @return string
	 */
	private function getTimelineOrderBySession(): string
	{
		return $this->session->get('network-tab')
			?? $this->pConfig->get($this->session->getLocalUserId(), 'network.view', 'selected_tab')
			?? '';
	}

	/**
	 * Returns the lst request parameters of the currently logged-in user
	 *
	 * @return array
	 */
	protected function getTimelineRequestBySession(): array
	{
		return $this->session->get('network-request')
			?? $this->pConfig->get($this->session->getLocalUserId(), 'network.view', 'request')
			?? [];
	}
}
