<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\WellKnown;

use Friendica\BaseModule;
use Friendica\Module\BaseApi;

/**
 * OAuth 2.0 Authorization Server Metadata, allowing clients to discover our OAuth endpoints instead of hard-coding them.
 * @see https://www.rfc-editor.org/rfc/rfc8414
 */
class OAuthAuthorizationServer extends BaseModule
{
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
			'grant_types_supported'                      => ['authorization_code', 'client_credentials'],
			'token_endpoint_auth_methods_supported'      => ['client_secret_post', 'client_secret_basic'],
			'revocation_endpoint_auth_methods_supported' => ['client_secret_post'],
			'service_documentation'                      => 'https://docs.joinmastodon.org/spec/oauth/',
		];

		$this->earlyJsonExit($metadata);
	}
}
