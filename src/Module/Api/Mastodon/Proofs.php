<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon;

use Friendica\Module\BaseApi;

/**
 * @see https://docs.joinmastodon.org/methods/proofs/
 */
class Proofs extends BaseApi
{
	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		$this->earlyJsonError(404, ['error' => 'Record not found']);
	}
}
