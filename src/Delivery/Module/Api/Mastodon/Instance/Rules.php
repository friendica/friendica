<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon\Instance;

use Friendica\Base\System\System;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

/**
 * Undocumented API endpoint
 */
class Rules extends BaseApi
{
	/**
	 * @throws InternalServerErrorException
	 */
	protected function rawContent(array $request = []): never
	{
		$this->earlyJsonExit(System::getRules());
	}
}
