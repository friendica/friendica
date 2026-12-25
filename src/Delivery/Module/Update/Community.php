<?php

/* Copyright (C) 2010-2026, the Friendica project
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * See update_profile.php for documentation
 */

namespace Friendica\Delivery\Module\Update;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\Mode;
use Friendica\Delivery\Http\Page;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Feature\Channel\Factory\Activity as ActivityFactory;
use Friendica\Feature\Channel\Factory\Community as CommunityFactory;
use Friendica\Feature\Channel\Repository\UserDefinedChannel;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\DI;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Module\Conversation\Community as CommunityModule;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Asynchronous update module for the community page
 *
 * @package Friendica\Delivery\Module\Update
 */
class Community extends CommunityModule
{
	public function __construct(
		UserDefinedChannel $channel,
		CommunityFactory $community,
		ConversationRenderer $conversationRenderer,
		StatusEditor $statusEditor,
		Page $page,
		SystemMessages $systemMessages,
		Mode $mode,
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
		parent::__construct($channel, $community, $conversationRenderer, $statusEditor, $page, $systemMessages, $mode, $session, $database, $pConfig, $config, $cache, $ActivityFactory, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		$this->parseRequest($request);

		$o = '';
		if ($this->update || $this->force) {
			$o = $this->conversationRenderer->renderThreaded($this->getCommunityItems(), ConversationRenderer::MODE_COMMUNITY, true, ConversationRenderer::ORDER_COMMENTED, DI::userSession()->getLocalUserId(), $request);
		}

		System::htmlUpdateExit($o);
	}
}
