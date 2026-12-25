<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\WellKnown;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * OAuth 2.0 Authorization Server Metadata, allowing clients to discover our OAuth endpoints instead of hard-coding them.
 * @see https://www.rfc-editor.org/rfc/rfc8414
 */
class OAuthAuthorizationServer extends BaseModule
{
	public function __construct(
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function rawContent(array $request = []): never
	{
		$metadata = [
			'issuer'                                     => (string) $this->baseUrl,
			'authorization_endpoint'                     => $this->baseUrl . '/oauth/authorize',
			'token_endpoint'                             => $this->baseUrl . '/oauth/token',
			'revocation_endpoint'                        => $this->baseUrl . '/oauth/revoke',
			'app_registration_endpoint'                  => $this->baseUrl . '/api/v1/apps',
			'scopes_supported'                           => [BaseApi::SCOPE_READ, BaseApi::SCOPE_WRITE, BaseApi::SCOPE_FOLLOW, BaseApi::SCOPE_PUSH],
			'response_types_supported'                   => ['code'],
			'response_modes_supported'                   => ['query'],
			'grant_types_supported'                      => ['authorization_code', 'client_credentials'],
			'token_endpoint_auth_methods_supported'      => ['client_secret_post', 'client_secret_basic'],
			'revocation_endpoint_auth_methods_supported' => ['client_secret_post'],
			'service_documentation'                      => 'https://docs.joinmastodon.org/spec/oauth/',
		];

		$this->earlyJsonExit($metadata);
	}
}
