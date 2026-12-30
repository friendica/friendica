<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FriendicaAddons\OldKind;

use Friendica\DI;
use GuzzleHttp\Client;

function forbidden(): void
{
	global $a;
	DI::logger();
	new Client();
	\GuzzleHttp\describe_type($_GET);
	echo $_SERVER['REQUEST_URI'], $GLOBALS['x'];
	header('Location: /');
	\setcookie('a', 'b');
	http_response_code(404);
	session_start();
	exit();
}

function alsoForbidden(): void
{
	die('no');
}
