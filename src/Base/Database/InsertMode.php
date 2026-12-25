<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Base\Database;

/**
 * What an insert does when the row collides with a primary or unique key
 */
enum InsertMode: int
{
	/** Fail on a duplicate */
	case Default = 0;
	/** Update the existing row */
	case Update = 1;
	/** Skip the row */
	case Ignore = 2;
}
