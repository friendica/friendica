<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Addon;

/**
 * Queues jobs of the addon to be run by the worker
 *
 * Every addon gets its own instance, so it can only queue its own jobs.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface BackgroundJobs
{
	// The values match the priorities of the worker
	public const PRIORITY_HIGH   = 20;
	public const PRIORITY_MEDIUM = 30;
	public const PRIORITY_LOW    = 40;

	/**
	 * @param string            $job  Name of a job the addon declares in JobProvider::getJobs()
	 * @param list<mixed>       $args Arguments of the job method, must be encodable as JSON
	 *
	 * @throws \JsonException if the arguments can't be encoded
	 */
	public function add(string $job, array $args = [], int $priority = self::PRIORITY_MEDIUM): void;
}
