<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Util;

use Friendica\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Response\GuzzleResponse;
use GuzzleHttp\Psr7\Response;

/**
 * Offline HTTP client that serves the given ActivityPub objects and accepts and records every POST request.
 */
class RecordingHttpClient extends OfflineHttpClient
{
	/** @var array<string, array<string, mixed>> Objects by URL that are served for GET requests */
	public array $objects = [];

	/** @var array<string, array<int, array<string, mixed>>> Decoded JSON bodies by URL */
	public array $posts = [];

	public function get(string $url, string $accept_content = HttpClientAccept::DEFAULT, array $opts = []): ICanHandleHttpResponses
	{
		if (!isset($this->objects[$url])) {
			return parent::get($url, $accept_content, $opts);
		}

		return new GuzzleResponse(new Response(200, ['Content-Type' => 'application/activity+json'], json_encode($this->objects[$url])), $url);
	}

	public function post(string $url, $params, array $headers = [], int $timeout = 0, string $request = ''): ICanHandleHttpResponses
	{
		$this->posts[$url][] = json_decode($params, true);

		return new GuzzleResponse(new Response(202), $url);
	}
}
