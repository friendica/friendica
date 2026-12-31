<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Friendica\Events;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\Core\L10n;
use Friendica\Database\DBA;
use Friendica\Model\Event;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\BaseApi;
use Friendica\Network\HTTPException;
use Friendica\Post\Deletion;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * API endpoint: /api/friendica/event_delete
 */


class Delete extends BaseApi
{
	public function __construct(private readonly Deletion $deletion, \Friendica\Factory\Api\Mastodon\Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, array $server, array $parameters = [])
	{
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'id' => 0,
		], $request);

		// params

		// error if no id specified
		if ($request['id'] == 0) {
			throw new HTTPException\BadRequestException('id not specified');
		}

		// error message if specified id is not in database
		if (!DBA::exists('event', ['uid' => $uid, 'id' => $request['id']])) {
			throw new HTTPException\BadRequestException('id not available');
		}

		// Deleting the post also deletes the event and announces the deletion, events without a post are deleted directly
		$eventid = $request['id'];
		$this->deletion->markForDeletion(['uid' => $uid, 'event-id' => $eventid]);
		Event::delete($eventid);

		$success = ['id' => $eventid, 'status' => 'deleted'];
		$this->response->addFormattedContent('event_delete', ['$result' => $success], $this->parameters['extension'] ?? null);
	}
}
