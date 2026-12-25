<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Security;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Event\LoggingOutEvent;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Feature\Auth\Cookie;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

/**
 * Logout module
 */
class Logout extends BaseModule
{
	/** @var ICanCache */
	protected $cache;
	/** @var Cookie */
	protected $cookie;
	/** @var IHandleUserSessions */
	protected $session;

	public function __construct(
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		ICanCache $cache,
		Cookie $cookie,
		IHandleUserSessions $session,
		private readonly EventDispatcherInterface $eventDispatcher,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->cache   = $cache;
		$this->cookie  = $cookie;
		$this->session = $session;
	}

	protected function post(array $request = [])
	{
		// @todo check if POST is really used here
		$this->rawContent($request);
	}

	/**
	 * Process logout requests
	 */
	protected function rawContent(array $request = [])
	{
		$visitor_home = null;
		if ($this->session->getRemoteUserId()) {
			$visitor_home = $this->session->getMyUrl();
			$this->cache->delete('zrlInit:' . $visitor_home);
		}

		$this->eventDispatcher->dispatch(new LoggingOutEvent());

		// If this is a trusted browser, redirect to the 2fa signout page
		if ($this->cookie->get('2fa_cookie_hash')) {
			$this->baseUrl->redirect('2fa/signout');
		}

		$this->cookie->clear();
		$this->session->clear();

		if ($visitor_home) {
			System::externalRedirect($visitor_home);
		} else {
			$this->baseUrl->redirect();
		}
	}
}
