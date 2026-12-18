<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * Hooks that run in their own worker job, for testing purpose only
 */

declare(strict_types=1);

function forktest_cron(): void {}

function forktest_notifier(array &$item): void {}

function forktest_expire(): void {}

function forktest_hook_fork(array &$fork): void
{
	if ($fork['name'] === 'notifier_normal') {
		$fork['execute'] = false;
	}
}
