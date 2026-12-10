<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Item;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Conversation\ConversationRenderer;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * Return rendered comments for a thread root uri-id.
 */
class Comments extends BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
		private readonly IManageConfigValues $config,
		private readonly ConversationRenderer $htmlRenderer,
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

	protected function rawContent(array $request = []): void
	{
		if ($this->config->get('system', 'block_public') && !$this->session->isAuthenticated()) {
			throw new UnauthorizedException($this->t('Access denied.'));
		}

		$uriId = (int) ($this->parameters['id'] ?? 0);
		if ($uriId <= 0) {
			throw new BadRequestException($this->t('Parameter id is missing.'));
		}

		$viewerUid = $this->session->getLocalUserId();
		$existing  = !empty($request['existing']) ? array_map(intval(...), explode(',', $request['existing'])) : [];
		$this->earlyHttpExit($this->htmlRenderer->renderCommentsByUriId($uriId, $viewerUid, $existing, !empty($request['display'])));
	}
}
