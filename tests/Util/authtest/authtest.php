<?php

// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

/**
 * Name: TEST-ADDON: Authentication "allow all"
 * Description: For testing purpose only
 * Version: 1.0
 * Author: Philipp Holzer <admin@philipp.info>
 */

use Friendica\Base\Hooks\Hook;
use Friendica\Domain\User\User;

function authtest_install(): void
{
	Hook::register('authenticate', 'tests/Util/authtest/authtest.php', 'authtest_authenticate');
}

function authtest_authenticate(&$b): void
{
	$b['authenticated'] = \Friendica\Test\Util\AuthTestConfig::$authenticated;
	$b['user_record']   = User::getById(\Friendica\Test\Util\AuthTestConfig::$user_id);
}
