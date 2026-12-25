<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Friendica\Events;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Post\Event;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Domain\Post\Deletion;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\BadRequestException;

/**
 * API endpoint: /api/friendica/event_delete
 */


class Delete extends BaseApi
{
	public function __construct(private readonly Deletion $deletion, \Friendica\Delivery\Api\Factory\Mastodon\Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, array $server, array $parameters = [])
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
			throw new BadRequestException('id not specified');
		}

		// error message if specified id is not in database
		if (!DBA::exists('event', ['uid' => $uid, 'id' => $request['id']])) {
			throw new BadRequestException('id not available');
		}

		// Deleting the post also deletes the event and announces the deletion, events without a post are deleted directly
		$eventid = $request['id'];
		$this->deletion->markForDeletion(['uid' => $uid, 'event-id' => $eventid]);
		Event::delete($eventid);

		$success = ['id' => $eventid, 'status' => 'deleted'];
		$this->response->addFormattedContent('event_delete', ['$result' => $success], $this->parameters['extension'] ?? null);
	}
}
