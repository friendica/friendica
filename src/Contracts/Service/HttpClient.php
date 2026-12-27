<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * Outbound requests
 *
 * @internal Proof of concept, no BC promise yet
 */
interface HttpClient
{
	public function post(string $url, $params, array $headers = [], int $timeout = 0, string $request = ''): HttpResponse;
}
