<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\OAuth;

use Friendica\Model\User;
use Friendica\Module\BaseApi;
use Friendica\Security\OAuth;

/**
 * @see https://docs.joinmastodon.org/methods/oauth/#token
 * @see https://aaronparecki.com/oauth-2-simplified/
 */
class Token extends BaseApi
{
	/**
	 * @internal
	 */
	protected function checkScope(): void {}

	protected function post(array $request = [])
	{
		$request = $this->getRequest([
			'client_id'     => '', // Client ID, obtained during app registration
			'client_secret' => '', // Client secret, obtained during app registration
			'redirect_uri'  => '', // Set a URI to redirect the user to. If this parameter is set to "urn:ietf:wg:oauth:2.0:oob" then the token will be shown instead. Must match one of the redirect URIs declared during app registration.
			'scope'         => 'read', // List of requested OAuth scopes, separated by spaces. Must be a subset of scopes declared during app registration. If not provided, defaults to "read".
			'code'          => '', // A user authorization code, obtained via /oauth/authorize
			'grant_type'    => '', // Set equal to "authorization_code" if code is provided in order to gain user-level access. Otherwise, set equal to "client_credentials" to obtain app-level access only.
		], $request);

		// AndStatus transmits the client data in the AUTHORIZATION header field, see https://github.com/andstatus/andstatus/issues/530
		$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
		if (empty($authorization)) {
			// workaround for HTTP-auth in CGI mode
			$authorization = $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
		}

		$basic_auth = false;
		if ((empty($request['client_id']) || empty($request['client_secret'])) && str_starts_with((string) $authorization, 'Basic ')) {
			// Per RFC2617, usernames can't contain a colon but password can,
			// so we cut on the first colon to obtain the username and the password
			// @see https://www.rfc-editor.org/rfc/rfc2617#section-2
			$datapair = explode(':', base64_decode(trim(substr((string) $authorization, 6))), 2);
			if (count($datapair) == 2) {
				$request['client_id']     = $datapair[0];
				$request['client_secret'] = $datapair[1];
				$basic_auth               = true;
			}
		}

		if (empty($request['client_id']) || empty($request['client_secret'])) {
			$this->logger->warning('Incomplete request data', ['provided' => array_keys(array_filter($request))]);
			$this->unauthorizedClient($basic_auth, $this->t('Incomplete request data'));
		}

		$grant_type = (string) $request['grant_type'];

		if (!in_array($grant_type, ['client_credentials', 'authorization_code'])) {
			$this->logger->warning('Unsupported or missing grant type', ['client_id' => $request['client_id'], 'grant_type' => $grant_type]);
			$this->logAndJsonError(400, $this->errorFactory->BadRequest('unsupported_grant_type', $this->t('Unsupported or missing grant type')));
		}

		if ($grant_type === 'client_credentials') {
			// the "client_credentials" are used as a token for the application itself, there is no redirection involved.
			// see https://www.rfc-editor.org/rfc/rfc6749#section-4.4 and https://aaronparecki.com/oauth-2-simplified/#client-credentials
			$application = OAuth::getApplicationByCredentials($request['client_id'], $request['client_secret']);
			if (empty($application)) {
				$this->unauthorizedClient($basic_auth, $this->t('Invalid data or unknown client'));
			}

			// An explicitly empty scope gets the same default as a missing one. Only the supported scopes are granted.
			$scope = implode(' ', OAuth::parseScopes(trim($request['scope']) ?: self::SCOPE_READ));
			if ($scope === '' || !OAuth::isScopeGranted($application, $scope)) {
				$this->logger->warning('Requested scope exceeds the registered scopes', ['scope' => $request['scope'], 'application' => $application['id']]);
				$this->logAndJsonError(400, $this->errorFactory->BadRequest('invalid_scope', $this->t('The requested scope is not allowed for this application')));
			}

			$token = OAuth::createTokenForUser($application, 0, $scope);
			if (empty($token)) {
				$this->logger->warning('The token could not be created', ['application' => $application['id']]);
				$this->logAndJsonError(500, $this->errorFactory->InternalError());
			}

			$object = new \Friendica\Object\Api\Mastodon\Token(
				$token['access_token'],
				'Bearer',
				$token['scopes'] ?? '',
				$token['created_at'],
				null,
			);

			$this->earlyJsonExit($object->toArray());
		}

		// The redirect_uri is mandatory for the authorization code, it is checked against the registered ones in OAuth::getApplication
		if (empty($request['redirect_uri'])) {
			$this->logger->warning('Missing redirect_uri', ['client_id' => $request['client_id']]);
			$this->logAndJsonError(400, $this->errorFactory->BadRequest('invalid_request', $this->t('Incomplete request data')));
		}

		$application = OAuth::getApplication($request['client_id'], $request['client_secret'], $request['redirect_uri']);
		if (empty($application)) {
			$this->unauthorizedClient($basic_auth, $this->t('Invalid data or unknown client'));
		}

		// now check for $grant_type === 'authorization_code'
		if (empty($request['code'])) {
			$this->logger->warning('Missing code', ['client_id' => $request['client_id']]);
			$this->logAndJsonError(400, $this->errorFactory->BadRequest('invalid_request', $this->t('Incomplete request data')));
		}

		// @todo Check that the redirect_uri is identical to the one of the authorization request (RFC 6749 4.1.3),
		// together with the PKCE code_verifier against the code_challenge (RFC 7636). Both have to be stored with the code.
		$token = OAuth::redeemCode($application, $request['code']);
		if (empty($token)) {
			$this->logger->notice('Code not found, outdated or already used', ['application' => $application['id']]);
			$this->logAndJsonError(400, $this->errorFactory->BadRequest('invalid_grant', $this->t('Code not found or expired')));
		}

		$owner = User::getOwnerDataById($token['uid']);

		$object = new \Friendica\Object\Api\Mastodon\Token(
			$token['access_token'],
			'Bearer',
			$token['scopes'] ?? '',
			$token['created_at'],
			$owner['url'],
		);

		$this->earlyJsonExit($object->toArray());
	}

	/**
	 * Reports invalid client credentials. When the client authenticated via the Authorization header,
	 * the response has to contain a WWW-Authenticate header (RFC 6749 5.2).
	 */
	private function unauthorizedClient(bool $basic_auth, string $error_description): never
	{
		if ($basic_auth) {
			$this->response->setHeader('Basic realm="Friendica"', 'WWW-Authenticate');
		}

		$this->logAndJsonError(401, $this->errorFactory->Unauthorized('invalid_client', $error_description));
	}
}
