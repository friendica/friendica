<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Ping;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\Mode;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Feature\Channel\Factory\Timeline as TimelineFactory;
use Friendica\Feature\Channel\Factory\Activity as ActivityFactory;
use Friendica\Feature\Channel\Repository\UserDefinedChannel;
use Friendica\Feature\Channel\Factory\Channel as ChannelFactory;
use Friendica\Feature\Channel\Factory\UserDefinedChannel as UserDefinedChannelFactory;
use Friendica\Feature\Channel\Factory\Community as CommunityFactory;
use Friendica\Feature\Channel\Factory\Network as NetworkFactory;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\PagesManager;
use Friendica\Delivery\Content\Widget\SidebarMenu;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Lock\Capability\ICanLock;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Module\Conversation\Network as NetworkModule;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

class Network extends NetworkModule
{
	public function __construct(
		private readonly ICanLock $lock,
		UserDefinedChannelFactory $userDefinedChannel,
		NetworkFactory $network,
		CommunityFactory $community,
		ChannelFactory $channelFactory,
		UserDefinedChannel $channel,
		AppHelper $appHelper,
		EventDispatcherInterface $eventDispatcher,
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
			$userDefinedChannel,
			$network,
			$community,
			$channelFactory,
			$channel,
			$appHelper,
			$eventDispatcher,
			$timeline,
			$systemMessages,
			$mode,
			$conversationRenderer,
			$statusEditor,
			$groupManager,
			$pagesManager,
			$page,
			$sidebarMenu,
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
	}

	protected function rawContent(array $request = [])
	{
		if (!$this->session->getLocalUserId()) {
			System::exit();
		}

		if (!empty($request['ping'])) {
			$request = $this->getTimelineRequestBySession();
		}

		if (!isset($request['p']) || !isset($request['item'])) {
			System::exit();
		}

		$this->parseRequest($request);

		if ($this->force || !is_null($this->maxId)) {
			$this->earlyHttpExit('');
		}

		$lockkey = 'network-ping-' . $this->session->getLocalUserId() . '-' . md5(json_encode([$this->selectedTab, $this->parameters]));
		if (!$this->lock->acquire($lockkey, 0)) {
			$this->logger->debug('Ping-1-lock', ['uid' => $this->session->getLocalUserId()]);
			$this->earlyHttpExit('');
		}

		$this->setPing(true);
		$this->itemsPerPage = 100;

		if ($this->channel->isTimeline($this->selectedTab) || $this->userDefinedChannel->isTimeline($this->selectedTab, $this->session->getLocalUserId())) {
			$items = $this->getChannelItems($request, $this->session->getLocalUserId());
		} elseif ($this->community->isTimeline($this->selectedTab)) {
			$items = $this->getCommunityItems();
		} else {
			$items = $this->getItems();
		}
		$this->lock->release($lockkey);
		$count = count($items);
		$this->earlyHttpExit(($count < 100) ? $count : '99+');
	}
}
