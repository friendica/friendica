<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\OAuth;

use Friendica\Delivery\Module\BaseApi;
use Friendica\Feature\Auth\OAuth;

/**
 * @see https://docs.joinmastodon.org/spec/oauth/
 */
class Revoke extends BaseApi
{
	/**
	 * @internal
	 */
	protected function checkScope(): void {}

	protected function post(array $request = [])
	{
		$request = $this->getRequest([
			'client_id'     => '', // Client ID, obtained during app registration
			'client_secret' => '', // Client secret, obtained during app registration
			'token'         => '', // The previously obtained token, to be invalidated
		], $request);

		if (!OAuth::revokeToken($request['client_id'], $request['client_secret'], $request['token'])) {
			$this->logger->notice('Unknown client', ['client_id' => $request['client_id']]);
			$this->logAndJsonError(401, $this->errorFactory->Unauthorized('invalid_client', $this->t('Invalid client credentials')));
		}

		$this->earlyJsonExit([]);
	}
}
