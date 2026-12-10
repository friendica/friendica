<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Calendar;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Post\Event;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * POST-Controller that remembers the calendar view the user has switched to
 */
class View extends BaseModule
{
	/** @var IHandleUserSessions */
	protected $session;
	/** @var IManagePersonalConfigValues */
	protected $pConfig;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IHandleUserSessions $session, IManagePersonalConfigValues $pConfig, array $server, EventDispatcherInterface $eventDispatcher, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);

		$this->session = $session;
		$this->pConfig = $pConfig;
	}

	protected function post(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new UnauthorizedException($this->t('Permission denied.'));
		}

		self::checkFormSecurityTokenForbiddenOnError('calendar-view');

		$view = $request['view'] ?? '';
		if (!is_string($view) || !array_key_exists($view, Event::getCalendarViews())) {
			throw new BadRequestException($this->t('Invalid Request'));
		}

		$this->pConfig->set($uid, 'calendar', 'default_view', $view);

		$this->response->setStatus(204);
		$this->response->setType(Response::TYPE_BLANK);
	}
}
