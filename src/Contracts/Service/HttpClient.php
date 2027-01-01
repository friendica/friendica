<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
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
	/**
	 * @param array<string, mixed>|string    $params  POST variables, an array is sent as form parameters, a string as the body
	 * @param array<string, string|string[]> $headers
	 * @param int                            $timeout in seconds, 0 for the default of the node
	 */
	public function post(string $url, $params, array $headers = [], int $timeout = 0): HttpResponse;
}
