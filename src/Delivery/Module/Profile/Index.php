<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Profile;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\Mode;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Delivery\Content\Conversation\StatusEditor;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\Widget\TagCloud;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Module\Response;
use Friendica\Feature\Profile\ProfileField\Repository\ProfileField;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Profile index router
 *
 * The default profile path (https://domain.tld/profile/username) has to serve the profile data when queried as an
 * ActivityPub endpoint, but it should show statuses to web users.
 *
 * Both these view have dedicated sub-paths,
 * respectively https://domain.tld/profile/username/profile and https://domain.tld/profile/username/conversations
 */
class Index extends BaseModule
{
	public function __construct(
		private readonly Mode $mode,
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly ConversationRenderer $conversationRenderer,
		private readonly StatusEditor $statusEditor,
		private readonly DateTimeFormat $dateTimeFormat,
		private readonly ProfileField $profileField,
		private readonly Page $page,
		private readonly IManageConfigValues $config,
		private readonly IHandleUserSessions $session,
		private readonly AppHelper $appHelper,
		private readonly Database $database,
		private readonly EventDispatcherInterface $eventDispatcher,
		private readonly GroupManager $groupManager,
		private readonly TagCloud $tagCloud,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		(new Profile($this->profileField, $this->page, $this->config, $this->pConfig, $this->session, $this->appHelper, $this->database, $this->eventDispatcher, $this->groupManager, $this->l10n, $this->baseUrl, $this->args, $this->logger, $this->profiler, $this->response, $this->server, $this->parameters))->rawContent();
	}

	protected function head(array $request = [])
	{
		$this->conversations()->head();
	}

	protected function content(array $request = []): string
	{
		return $this->conversations()->content();
	}

	private function conversations(): Conversations
	{
		/** @var Response $response */
		$response = $this->response;
		return (new Conversations($this->mode, $this->pConfig, $this->conversationRenderer, $this->statusEditor, $this->session, $this->config, $this->dateTimeFormat, $this->page, $this->appHelper, $this->tagCloud, $this->l10n, $this->baseUrl, $this->args, $this->logger, $this->profiler, $response, $this->server, $this->parameters));
	}
}
