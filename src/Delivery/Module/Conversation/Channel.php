<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Conversation;

use Friendica\Base\App\Mode;
use Friendica\Delivery\Content\BoundariesPager;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Feature\Channel\Entity\Channel as ChannelEntity;
use Friendica\Feature\Channel\Factory\UserDefinedChannel as UserDefinedChannelFactory;
use Friendica\Feature\Channel\Factory\Timeline as TimelineFactory;
use Friendica\Feature\Channel\Factory\Activity as ActivityFactory;
use Friendica\Feature\Channel\Repository\UserDefinedChannel as ChannelRepository;
use Friendica\Feature\Channel\Factory\Channel as ChannelFactory;
use Friendica\Feature\Channel\Factory\Community as CommunityFactory;
use Friendica\Feature\Channel\Factory\Network as NetworkFactory;
use Friendica\Delivery\Content\Feature;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Text\HTML;
use Friendica\Delivery\Content\Widget;
use Friendica\Delivery\Content\Widget\SidebarMenu;
use Friendica\Delivery\Content\Widget\TrendingTags;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Security\Login;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Delivery\Http\Page;

class Channel extends Timeline
{
	/** @var TimelineFactory */
	protected $timeline;
	/** @var ConversationRenderer */
	protected $conversationRenderer;
	/** @var StatusEditor */
	protected $statusEditor;
	/** @var Page */
	protected $page;
	/** @var SidebarMenu */
	protected $sidebarMenu;
	/** @var SystemMessages */
	protected $systemMessages;
	/** @var ChannelFactory */
	protected $channel;
	/** @var UserDefinedChannelFactory */
	protected $userDefinedChannel;
	/** @var CommunityFactory */
	protected $community;
	/** @var NetworkFactory */
	protected $networkFactory;

	public function __construct(UserDefinedChannelFactory $userDefinedChannel, NetworkFactory $network, CommunityFactory $community, ChannelFactory $channelFactory, ChannelRepository $channel, TimelineFactory $timeline, ConversationRenderer $conversationRenderer, StatusEditor $statusEditor, Page $page, SidebarMenu $sidebarMenu, SystemMessages $systemMessages, Mode $mode, IHandleUserSessions $session, Database $database, IManagePersonalConfigValues $pConfig, IManageConfigValues $config, ICanCache $cache, ActivityFactory $ActivityFactory, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($channel, $mode, $session, $database, $pConfig, $config, $cache, $ActivityFactory, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->timeline             = $timeline;
		$this->conversationRenderer = $conversationRenderer;
		$this->statusEditor         = $statusEditor;
		$this->page                 = $page;
		$this->sidebarMenu          = $sidebarMenu;
		$this->systemMessages       = $systemMessages;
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

		$t = Renderer::getMarkupTemplate("community.tpl");
		$o = Renderer::replaceMacros($t, [
			'$content' => '',
			'$header'  => '',
		]);

		if (!$this->raw) {
			$tabs = $this->getTabArray($this->channel->getTimelines($this->session->getLocalUserId()), 'channel');
			$tabs = array_merge($tabs, $this->getTabArray($this->channelRepository->selectByUid($this->session->getLocalUserId()), 'channel'));
			$tabs = array_merge($tabs, $this->getTabArray($this->community->getTimelines(true), 'channel'));

			$tab_tpl = Renderer::getMarkupTemplate('common_tabs.tpl');
			$o .= Renderer::replaceMacros($tab_tpl, ['$tabs' => $tabs, '$more' => $this->l10n->t('More')]);

			Nav::setSelected('channel');

			$this->page['aside'] .= $this->sidebarMenu->getHTML($this->session->getLocalUserId(), SidebarMenu::CHANNELS);

			$this->page['aside'] .= Widget::accountTypes('channel/' . $this->selectedTab, $this->accountTypeString);

			if (!in_array($this->selectedTab, [ChannelEntity::FOLLOWERS, ChannelEntity::FORYOU, ChannelEntity::DISCOVER])) {
				$this->page['aside'] .= $this->getNoSharerWidget('channel');
			}

			if (Feature::isEnabled($this->session->getLocalUserId(), Feature::TRENDING_TAGS) && !$this->sidebarMenu->replaces($this->session->getLocalUserId(), Feature::TRENDING_TAGS)) {
				$this->page['aside'] .= TrendingTags::getHTML($this->selectedTab);
			}

			// We need the editor here to be able to reshare an item.
			$o .= $this->statusEditor->renderEditor([], 0, true);
		}

		if ($this->channel->isTimeline($this->selectedTab) || $this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId())) {
			$items = $this->getChannelItems($request, $this->session->getLocalUserId());
			$order = 'created';
		} else {
			$items = $this->getCommunityItems();
			$order = 'commented';
		}

		if (!$this->database->isResult($items)) {
			$this->systemMessages->addNotice($this->l10n->t('No results.'));
			return $o;
		}

		$o .= $this->conversationRenderer->renderThreaded($items, ConversationRenderer::MODE_CHANNEL, $this->raw, $order, $this->session->getLocalUserId(), $request);

		$pager = new BoundariesPager(
			$this->l10n,
			$this->args->getQueryString(),
			$items[array_key_first($items)][$order],
			$items[array_key_last($items)][$order],
			$this->itemsPerPage,
		);

		if ($this->pConfig->get($this->session->getLocalUserId(), 'system', 'infinite_scroll', true)) {
			$o .= HTML::scrollLoader($request);
		} else {
			$o .= $pager->renderMinimal(count($items));
		}

		return $o;
	}

	/**
	 * Computes module parameters from the request and local configuration
	 *
	 * @throws BadRequestException
	 * @throws ForbiddenException
	 */
	protected function parseRequest(array $request)
	{
		parent::parseRequest($request);

		if (!$this->selectedTab) {
			$this->selectedTab = ChannelEntity::FORYOU;
		}

		if (!$this->channel->isTimeline($this->selectedTab) && !$this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId()) && !$this->community->isTimeline($this->selectedTab)) {
			throw new BadRequestException($this->l10n->t('Channel not available.'));
		}

		$this->maxId = $request['last_created']  ?? $this->maxId;
		$this->minId = $request['first_created'] ?? $this->minId;
	}
}
