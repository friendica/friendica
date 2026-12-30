<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace FriendicaAddons\NewKind;

use Friendica\Contracts\Service\L10n;
use Psr\Log\LoggerInterface;

require_once __DIR__ . '/vendor/acme/Library.php';

function allowed(L10n $l10n, LoggerInterface $logger, \DateTimeImmutable $now): string
{
	$logger->info($now->format('c'));
	$library = new \Acme\Library();

	return trim($l10n->t('Report Bug') . $library::class);
}
