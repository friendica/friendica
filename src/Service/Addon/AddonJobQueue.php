<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Contracts\Service\BackgroundJobs;
use Friendica\Core\Worker;

/**
 * Queues the jobs of one addon as `AddonJob` worker jobs
 *
 * @internal
 */
final readonly class AddonJobQueue implements BackgroundJobs
{
	public function __construct(private string $addonId) {}

	public function add(string $job, array $args = [], int $priority = self::PRIORITY_MEDIUM): void
	{
		// Worker::add() would silently queue an empty parameter list
		json_encode($args, JSON_THROW_ON_ERROR);

		Worker::add($priority, 'AddonJob', $this->addonId, $job, array_values($args));
	}
}
