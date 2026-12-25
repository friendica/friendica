<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Delivery\Protocol\ActivityPub\Transmitter;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

class ForwardReport
{
	/**
	 * @throws InternalServerErrorException
	 * @throws \Exception
	 */
	public static function execute(int $reportId): void
	{
		Transmitter::sendModerationReport($reportId);
	}
}
