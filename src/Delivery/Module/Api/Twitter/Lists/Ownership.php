<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Twitter\Lists;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Database\Database;
use Friendica\Delivery\Api\Factory\Friendica\Circle as FriendicaCircle;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Domain\Contact\Contact;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Returns all circles the user owns.
 *
 * @see https://developer.twitter.com/en/docs/accounts-and-users/create-manage-lists/api-reference/get-lists-ownerships
 */
class Ownership extends BaseApi
{
	public function __construct(private readonly Database $dba, private readonly FriendicaCircle $friendicaCircle, \Friendica\Delivery\Api\Factory\Mastodon\Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, array $server, array $parameters = [])
	{
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}
	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(BaseApi::SCOPE_READ);
		$uid = BaseApi::getCurrentUserID();

		$circles = $this->dba->selectToArray('group', [], ['deleted' => false, 'uid' => $uid, 'cid' => null]);

		// loop through all circles
		$lists = [];

		foreach ($circles as $circle) {
			$lists[] = $this->friendicaCircle->createFromId($circle['id']);
		}

		$this->response->addFormattedContent('statuses', ['lists' => ['lists' => $lists]], $this->parameters['extension'] ?? null, Contact::getPublicIdByUserId($uid));
	}
}
