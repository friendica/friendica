<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\User\AccountMove\Enum;

enum MoveResult
{
	case Started;
	/** The address is no reachable ActivityPub account */
	case NotFound;
	/** The new account doesn't list the old one as an alias */
	case NotAliased;
}
