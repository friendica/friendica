<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module;

use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Post\Item;
use Friendica\Domain\User\User;
use Friendica\Delivery\Protocol\Feed as ProtocolFeed;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * Provides public Atom feeds
 *
 * Currently supported:
 * - /feed/[nickname]/ => posts
 * - /feed/[nickname]/posts => posts
 * - /feed/[nickname]/comments => comments
 * - /feed/[nickname]/replies => comments
 * - /feed/[nickname]/activity => activity
 *
 * @author Hypolite Petovan <hypolite@mrpetovan.com>
 */
class Feed extends BaseModule
{
	protected function rawContent(array $request = [])
	{
		$nick = $this->parameters['nickname'] ?? '';
		$type = $this->parameters['type']     ?? null;
		switch ($type) {
			case 'posts':
			case 'comments':
			case 'activity':
				// Correct type names, no change needed
				break;
			case 'replies':
				$type = 'comments';
				break;
			default:
				$type = 'posts';
		}

		$last_update = $this->getRequestValue($request, 'last_update', '');

		$owner = User::getOwnerDataByNick($nick);
		if (!$owner || $owner['account_expired'] || $owner['account_removed']) {
			throw new NotFoundException($this->t('User not found.'));
		}

		if ($owner['blocked']) {
			throw new UnauthorizedException($this->t('Access to this profile has been restricted.'));
		}

		Item::incrementOutbound(Protocol::FEED);

		$feed = ProtocolFeed::atom($owner, $last_update, 10, $type);

		$this->earlyHttpExit($feed, Response::TYPE_ATOM);
	}
}
