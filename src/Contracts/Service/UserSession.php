<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * The user of the current request
 *
 * @internal Proof of concept, no BC promise yet
 */
interface UserSession
{
	/**
	 * @return int|false the user id, false if nobody is logged in
	 */
	public function getLocalUserId();
}
