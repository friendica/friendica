<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Ping;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Contact\Contact as ModelContact;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Number of threads on the conversations page of a contact that are newer than the ones shown on the page
 */
class Contact extends BaseModule
{
	public function __construct(private readonly IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		$uid  = $this->session->getLocalUserId();
		$pcid = $uid ? ModelContact::getPublicContactId((int) $this->parameters['id'], $uid) : 0;

		// Only the first page is updated
		if (!$pcid || empty($request['first_created']) || !empty($request['page'])) {
			$this->earlyHttpExit('');
		}

		$count = ModelContact::countNewThreadsFromId($pcid, $uid, $request['first_created']);

		$this->earlyHttpExit($count < 100 ? (string) $count : '99+');
	}
}
