<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Blocklist\Domain;

use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Feature\Moderation\DomainPatternBlocklist;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

class Download extends \Friendica\Delivery\Module\BaseModule
{
	public function __construct(private readonly DomainPatternBlocklist $blocklist, private readonly IHandleUserSessions $session, private readonly IManageConfigValues $config, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * @param array $request
	 *
	 * @return void
	 * @throws \Exception
	 */
	protected function rawContent(array $request = [])
	{
		if (!$this->config->get('blocklist', 'public') && !$this->session->isAuthenticated()) {
			throw new UnauthorizedException();
		}

		$hash = md5(json_encode($this->blocklist->get(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

		$etag = 'W/"' . $hash . '"';
		if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') == $etag) {
			header('HTTP/1.1 304 Not Modified');
			System::exit();
		}

		header('Content-Type: text/csv');
		header('Content-Transfer-Encoding: Binary');
		header('Content-disposition: attachment; filename="' . $this->baseUrl->getHost() . '_domain_blocklist_' . substr($hash, 0, 6) . '.csv"');
		header("Etag: $etag");

		$this->blocklist->exportToFile('php://output');

		System::exit();
	}
}
