<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Moderation;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\Database;
use Friendica\Feature\Account\Register;
use Friendica\Delivery\Module\BaseModeration;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Http\SystemMessages;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

class Summary extends BaseModeration
{
	public function __construct(private readonly Database $database, Page $page, AppHelper $appHelper, SystemMessages $systemMessages, IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($page, $appHelper, $systemMessages, $session, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		parent::content();

		$accounts = [
			[$this->t('Personal Page'), 0],
			[$this->t('Organisation Page'), 0],
			[$this->t('News Page'), 0],
			[$this->t('Community Group'), 0],
			[$this->t('Channel Relay'), 0],
		];

		$users = 0;

		$accountTypeCountStmt = $this->database->p('SELECT `account-type`, COUNT(`uid`) AS `count` FROM `user` WHERE `uid` != ? GROUP BY `account-type`', 0);
		while ($AccountTypeCount = $this->database->fetch($accountTypeCountStmt)) {
			$accounts[$AccountTypeCount['account-type']][1] = $AccountTypeCount['count'];
			$users += $AccountTypeCount['count'];
		}
		$this->database->close($accountTypeCountStmt);

		$this->logger->debug('accounts', ['accounts' => $accounts]);

		$pending = Register::getPendingCount();

		$t = Renderer::getMarkupTemplate('moderation/summary.tpl');
		return Renderer::replaceMacros($t, [
			'$title'               => $this->t('Moderation'),
			'$page'                => $this->t('Summary'),
			'$users'               => [$this->t('Registered users'), $users],
			'$accounts'            => $accounts,
			'$pending'             => [$this->t('Pending registrations'), $pending],
			'$warningtext'         => [],
			'$account_type_header' => $this->t('Registered accounts by type'),
		]);
	}
}
