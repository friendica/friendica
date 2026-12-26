<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Addon;

/**
 * For addons that do work in the background
 *
 * @internal Proof of concept, no BC promise yet
 */
interface JobProvider
{
	/**
	 * @return array<string, string> job name => method of this object, for BackgroundJobs::add()
	 */
	public function getJobs(): array;
}
