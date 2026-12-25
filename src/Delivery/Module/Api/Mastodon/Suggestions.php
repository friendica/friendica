<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\DI;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Domain\Contact\Relation;

/**
 * @see https://docs.joinmastodon.org/methods/accounts/suggestions/
 */
class Suggestions extends BaseApi
{
	/**
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'limit' => 40, // Maximum number of results to return. Defaults to 40.
		], $request);

		$suggestions = Relation::getCachedSuggestions($uid, 0, $request['limit']);

		$accounts = [];

		foreach ($suggestions as $suggestion) {
			$accounts[] = [
				'source'  => 'past_interactions',
				'account' => DI::mstdnAccount()->createFromContactId($suggestion['id'], $uid),
			];
		}

		$this->earlyJsonExit($accounts);
	}
}
