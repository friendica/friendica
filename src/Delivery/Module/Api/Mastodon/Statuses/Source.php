<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon\Statuses;

use Friendica\DI;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Network\HTTPException\NotFoundException;

/**
 * @see https://docs.joinmastodon.org/methods/statuses/#source
 */
class Source extends BaseApi
{
	/**
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_READ);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$id = $this->parameters['id'];

		if (!Post::exists(['uri-id' => $id, 'uid' => [0, $uid]])) {
			throw new NotFoundException('Item with URI ID ' . $id . ' not found' . ($uid ? ' for user ' . $uid : '.'));
		}

		$source = DI::mstdnStatusSource()->createFromUriId($id, $uid);

		$this->earlyJsonExit($source->toArray());
	}
}
