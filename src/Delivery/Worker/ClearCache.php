<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Base\Util\DateTimeFormat;

/**
 * Clear cache entries
 */
class ClearCache
{
	public static function execute()
	{
		// clear old cache
		DI::cache()->clear();

		// Delete the cached "parsed_url" entries that are expired
		DBA::delete('parsed_url', ["`expires` < ?", DateTimeFormat::utcNow()]);
	}
}
