<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Core\Worker\Enum;

/**
 * Commands passed to the Notifier and Delivery workers.
 * Worker arguments are stored as JSON, so callers pass the backing value.
 */
enum NotifierCommand: string
{
	case Mail          = 'mail';
	case Suggestion    = 'suggest';
	case Relocation    = 'relocate';
	case Deletion      = 'drop';
	case Post          = 'wall-new';
	case Removal       = 'removeme';
	case ProfileUpdate = 'profileupdate';
	case Move          = 'move';
}
