<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Base\Lock\Enum;

use Friendica\Base\Cache\Type\DatabaseCache;

/**
 * Enumeration for lock types
 *
 * There's no "Cache" lock type, because the type depends on the concrete, used cache
 */
abstract class Type
{
	public const DATABASE  = DatabaseCache::NAME;
	public const SEMAPHORE = 'semaphore';
}
