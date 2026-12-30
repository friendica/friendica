<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FriendicaAddons\NewKind;

use Friendica\Contracts;
use Friendica\Contracts\{Service\L10n, Service\Config};

function builtins(L10n $l10n, Config $config, Contracts\Service\BaseUrl $baseUrl): string
{
	$normalizer = new \Normalizer();
	$error      = new \ValueError();
	getallheaders();

	return implode(PHP_EOL, array_map('trim', [$error->getMessage(), $normalizer::class]));
}
