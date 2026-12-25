<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Worker;

use Friendica\Delivery\Protocol\ActivityPub\Processor;

/**
 * Fetch the current counts of a remote poll
 */
class RefreshPoll
{
	/**
	 * @param integer $uri_id Id of the item-uri table entry of the question
	 */
	public static function execute(int $uri_id): void
	{
		Processor::refreshQuestionByUriId($uri_id);
	}
}
