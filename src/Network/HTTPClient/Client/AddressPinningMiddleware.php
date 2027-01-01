<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Network\HTTPClient\Client;

use Friendica\Util\Network;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\RequestInterface;
use Psr\Log\LoggerInterface;

/**
 * Connects every request, redirects included, only to the addresses that passed the private network check.
 *
 * Must sit below the redirect middleware in the handler stack, so it sees every hop.
 */
final readonly class AddressPinningMiddleware
{
	public function __construct(private LoggerInterface $logger) {}

	public function __invoke(callable $handler): callable
	{
		return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
			$uri       = $request->getUri();
			$addresses = Network::getPinnedAddresses($uri);

			if ($addresses === []) {
				$this->logger->notice('Target is not on the public internet or cannot be resolved.', ['url' => $uri]);
				return Create::rejectionFor(new RequestException('Target is not allowed: ' . $uri, $request));
			}

			// A proxy resolves the target itself, the client only connects to the proxy.
			if ($addresses !== null && empty($options[RequestOptions::PROXY])) {
				// Same condition as in Guzzle's handler selection
				if (!empty($options[RequestOptions::STREAM]) && ini_get('allow_url_fopen')) {
					[$request, $options] = self::pinStream($request, $options, $addresses[0]);
				} else {
					$options['curl'][CURLOPT_RESOLVE] ??= [];
					$options['curl'][CURLOPT_RESOLVE][] = Network::getCurlResolveEntry($uri, $addresses);
				}
			}

			return $handler($request, $options);
		};
	}

	/**
	 * Guzzle's stream handler resolves the host on its own and offers no pinning.
	 *
	 * With HTTPS the certificate check rejects every other server before the request is sent.
	 * Plain HTTP has no such check, so the request goes directly to the checked address and keeps its Host header.
	 *
	 * @return array{0: RequestInterface, 1: array}
	 */
	private static function pinStream(RequestInterface $request, array $options, string $address): array
	{
		$uri = $request->getUri();

		if ($uri->getScheme() === 'https') {
			$options[RequestOptions::VERIFY] = ($options[RequestOptions::VERIFY] ?? true) ?: true;
			return [$request, $options];
		}

		$host = str_contains($address, ':') ? '[' . $address . ']' : $address;

		return [$request->withUri($uri->withHost($host), true), $options];
	}
}
