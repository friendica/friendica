<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Item;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Contact\Service\OwnerThreadSeen;
use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\VideoManager;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Session\FormSecurityToken;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Marks posts as seen that the user has looked at or interacted with in a timeline
 */
class Seen extends BaseModule
{
	public function __construct(
		private readonly OwnerThreadSeen $seen,
		private readonly GroupManager $groupManager,
		private readonly VideoManager $videoManager,
		private readonly FeedManager $feedManager,
		private readonly IHandleUserSessions $session,
		private readonly FormSecurityToken $formSecurityToken,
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

	protected function post(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		if (!$this->formSecurityToken->isRequestValid($request, $this->server, 'action')) {
			$this->earlyJsonError(403, ['token' => $this->formSecurityToken->create('action')]);
		}

		$uriIds = array_values(array_unique(array_filter(array_map(intval(...), explode(',', (string) ($request['uri-ids'] ?? ''))))));
		if (empty($uriIds)) {
			throw new BadRequestException();
		}

		$this->seen->markPostsSeen($uid, $uriIds);

		$this->groupManager->invalidateUnreadCache($uid);
		$this->videoManager->invalidateNewCache($uid);
		$this->feedManager->invalidateNewCache($uid);

		$this->earlyJsonExit(['result' => 'success']);
	}
}
