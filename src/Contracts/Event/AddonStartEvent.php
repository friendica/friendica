<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

use Psr\Container\ContainerInterface;

/**
 * Hands the requested services to an addon
 *
 * @internal Proof of concept, no BC promise yet
 */
interface AddonStartEvent
{
	public function getContainer(): ContainerInterface;
}
