<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\Delivery\Content\Smilies;
use Friendica\DI;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

/**
 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests
 */
class CustomEmojis extends BaseApi
{
	/**
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 * @see https://docs.joinmastodon.org/methods/accounts/follow_requests#pending-follows
	 */
	protected function rawContent(array $request = []): never
	{
		$emojis = DI::mstdnEmoji()->createCollectionFromSmilies(Smilies::getList());

		$this->earlyJsonExit($emojis->getArrayCopy());
	}
}
