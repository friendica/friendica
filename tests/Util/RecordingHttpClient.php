<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util;

use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Response\GuzzleResponse;

/**
 * Offline HTTP client that accepts and records every POST request.
 */
class RecordingHttpClient extends OfflineHttpClient
{
	/** @var array<string, array<int, array<string, mixed>>> Decoded JSON bodies by URL */
	public array $posts = [];

	public function post(string $url, $params, array $headers = [], int $timeout = 0, string $request = ''): ICanHandleHttpResponses
	{
		$this->posts[$url][] = json_decode($params, true);

		return new GuzzleResponse(new \GuzzleHttp\Psr7\Response(202), $url);
	}
}
