<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\ActivityPub;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\User;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Util\HTTPSignature;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;

/**
 * ActivityPub Followers
 */
class Followers extends BaseModule
{
	protected function rawContent(array $request = [])
	{
		if (empty($this->parameters['nickname'])) {
			throw new \Friendica\Base\Network\HTTPException\NotFoundException();
		}

		// @TODO: Replace with parameter from router
		$owner = User::getOwnerDataByNick($this->parameters['nickname']);
		if (empty($owner)) {
			throw new \Friendica\Base\Network\HTTPException\NotFoundException();
		}

		$page = !empty($request['page']) ? (int) $request['page'] : null;

		$followers = Transmitter::getContacts($owner, [Contact::FOLLOWER, Contact::FRIEND], 'followers', $page, (string) HTTPSignature::getSigner('', $_SERVER));

		$this->earlyJsonExit($followers, 'application/activity+json');
	}
}
