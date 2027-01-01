<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

use Psr\Container\ContainerInterface;

/**
 * Hands the requested services to an addon
 *
 * @internal No BC promise until the official addons have proven it
 */
interface AddonStartEvent
{
	public function getContainer(): ContainerInterface;
}
