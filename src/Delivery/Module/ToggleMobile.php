<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleSessions;
use Friendica\Base\System\System;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Util;
use GuzzleHttp\Psr7\Uri;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

/**
 * Toggles the mobile view (on/off)
 */
class ToggleMobile extends BaseModule
{
	public function __construct(private readonly IHandleSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Util\Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		$address = $request['address'] ?? '' ?: $this->baseUrl;

		$uri = new Uri($address);

		if (!$this->baseUrl->isLocalUri($uri)) {
			throw new BadRequestException();
		}

		$this->session->set('show-mobile', !isset($request['off']));

		System::externalRedirect((string) $uri);
	}
}
