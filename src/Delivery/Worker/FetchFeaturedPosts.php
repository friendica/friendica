<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\DI;
use Friendica\Delivery\Protocol\ActivityPub\Processor;

class FetchFeaturedPosts
{
	/**
	 * Fetch featured posts from a contact with the given URL
	 * @param string $url Contact URL
	 */
	public static function execute(string $url)
	{
		DI::logger()->info('Start fetching featured posts', ['url' => $url]);
		Processor::fetchFeaturedPosts($url);
		DI::logger()->info('Finished fetching featured posts', ['url' => $url]);
	}
}
