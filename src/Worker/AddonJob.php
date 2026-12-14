<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Worker;

use Friendica\DI;
use Friendica\Service\Addon\AddonManager;

/**
 * Runs a job of an addon with a bootstrap.php
 */
class AddonJob
{
	/**
	 * @param list<mixed> $args
	 */
	public static function execute(string $addonId, string $job, array $args = []): void
	{
		DI::getDice()->create(AddonManager::class)->runJob($addonId, $job, $args);
	}
}
