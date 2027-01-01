<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Event;

/**
 * Event is emitted once the home page is visited.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface HomeInitEvent
{
	final public const NAME = 'friendica.home_init';
}
