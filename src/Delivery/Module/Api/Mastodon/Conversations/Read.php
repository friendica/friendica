<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon\Conversations;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Network\HTTPException\NotFoundException;

/**
 * @see https://docs.joinmastodon.org/methods/timelines/conversations/
 */
class Read extends BaseApi
{
	protected function post(array $request = [])
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$mail = DBA::selectFirst('mail', ['parent-uri'], ['id' => $this->parameters['id'], 'uid' => $uid]);
		if (!$mail) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		DBA::update('mail', ['seen' => true], ['parent-uri' => $mail['parent-uri'], 'uid' => $uid]);

		try {
			$this->earlyJsonExit(DI::mstdnConversation()->createFromMailId($uid, (int) $this->parameters['id'])->toArray());
		} catch (NotFoundException) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}
	}
}
