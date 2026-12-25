<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Worker;

use Friendica\Domain\Contact\Avatar;

/**
 * Removes avatar cache files that are older than the configured maximum age
 */
class ExpireAvatarCache
{
	public static function execute()
	{
		Avatar::expireCache();
	}
}
