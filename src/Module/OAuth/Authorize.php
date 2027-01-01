<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\OAuth;

use Friendica\DI;
use Friendica\Module\BaseApi;
use Friendica\Security\OAuth;

/**
 * @see https://docs.joinmastodon.org/spec/oauth/
 * @see https://aaronparecki.com/oauth-2-simplified/
 */
class Authorize extends BaseApi
{
	private static $oauth_code = '';

	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		// The consent is only valid for the application it was given for and only for this single request
		$acknowledged = DI::session()->get('oauth_acknowledge');
		DI::session()->remove('oauth_acknowledge');

		$request = $this->getRequest([
			'force_login'   => '', // Forces the user to re-login, which is necessary for authorizing with multiple accounts from the same instance.
			'response_type' => '', // Should be set equal to "code".
			'client_id'     => '', // Client ID, obtained during app registration.
			'client_secret' => '', // Isn't normally provided. We will use it if present.
			'redirect_uri'  => '', // Set a URI to redirect the user to. If this parameter is set to "urn:ietf:wg:oauth:2.0:oob" then the authorization code will be shown instead. Must match one of the redirect URIs declared during app registration.
			'scope'         => 'read', // List of requested OAuth scopes, separated by spaces (or by pluses, if using query parameters). Must be a subset of scopes declared during app registration. If not provided, defaults to "read".
			'state'         => '',
			'oauth_denied'  => '', // Internal marker set by the acknowledge page when the user declined the request.
		], $request);

		// client_id and redirect_uri have to be validated first: only once we know the redirect_uri is one the
		// application actually registered is it safe to report further errors by redirecting there (RFC 6749 4.1.2.1).
		if (empty($request['client_id']) || empty($request['redirect_uri'])) {
			$this->logger->warning('Incomplete request data', ['client_id' => $request['client_id'], 'redirect_uri' => $request['redirect_uri']]);
			$this->logAndJsonError(400, $this->errorFactory->BadRequest('invalid_request', $this->t('Incomplete request data')));
		}

		$application = OAuth::getApplication($request['client_id'], $request['client_secret'], $request['redirect_uri']);
		if (empty($application)) {
			$this->logger->warning('An application could not be fetched.', ['client_id' => $request['client_id'], 'redirect_uri' => $request['redirect_uri']]);
			$this->logAndJsonError(401, $this->errorFactory->Unauthorized('invalid_client', $this->t('Invalid data or unknown client')));
		}

		$uid = DI::userSession()->getLocalUserId();

		if (!empty($request['oauth_denied'])) {
			$this->logger->info('User denied the authorization request', ['application' => $application['name'], 'uid' => $uid]);
			$this->authorizeError($request, $uid, 'access_denied', $this->t('The user has denied the request for authorization.'));
		}

		if ($request['response_type'] != 'code') {
			$this->logger->warning('Unsupported or missing response type', ['client_id' => $request['client_id'], 'response_type' => $request['response_type']]);
			$this->authorizeError($request, $uid, 'unsupported_response_type', $this->t('Unsupported or missing response type'));
		}

		// An explicitly empty scope gets the same default as a missing one. Only the supported scopes are granted.
		$scope = implode(' ', OAuth::parseScopes(trim($request['scope']) ?: self::SCOPE_READ));
		if ($scope === '' || !OAuth::isScopeGranted($application, $scope)) {
			$this->logger->warning('Requested scope exceeds the registered scopes', ['scope' => $request['scope'], 'application' => $application['id']]);
			$this->authorizeError($request, $uid, 'invalid_scope', $this->t('The requested scope is not allowed for this application'));
		}

		$request['scope'] = $scope;

		// @todo Support PKCE (code_challenge/code_challenge_method), see RFC 7636

		if (filter_var($request['force_login'], FILTER_VALIDATE_BOOLEAN) && !empty($uid)) {
			$this->logger->info('Force fresh login for OAuth authorization', ['uid' => $uid]);
			// Clearing only the session isn't sufficient, the "remember me" cookie would log the user in again right away.
			DI::cookie()->clear();
			DI::session()->clear();
			$uid = 0;
		}

		// Only the known parameters are passed on. force_login is dropped, otherwise we'd log the freshly authenticated user out again.
		// The client_secret isn't needed for the authorization and would end up in the browser history and in access logs.
		$redirect = http_build_query(array_filter([
			'response_type' => $request['response_type'],
			'client_id'     => $request['client_id'],
			'redirect_uri'  => $request['redirect_uri'],
			'scope'         => $request['scope'],
			'state'         => $request['state'],
		], fn ($value): bool => $value !== ''));

		if (empty($uid)) {
			$this->logger->info('Redirect to login');
			$this->appHelper->redirect('login?' . http_build_query(['return_authorize' => $redirect]));
		} else {
			$this->logger->info('Already logged in user', ['uid' => $uid]);
		}

		// The user is asked again when the application requests more than the existing token grants
		$existing = OAuth::getTokenForUser($application, $uid);
		if ((empty($existing) || !OAuth::isScopeGranted($existing, $request['scope'])) && $acknowledged !== $application['client_id']) {
			$this->logger->info('Redirect to acknowledge');
			$this->appHelper->redirect('oauth/acknowledge?' . http_build_query(['return_authorize' => $redirect]));
		}

		$token = OAuth::createTokenForUser($application, $uid, $request['scope']);
		if (!$token) {
			$this->authorizeError($request, $uid, 'server_error', $this->t('The token could not be created.'));
		}

		if ($request['redirect_uri'] !== 'urn:ietf:wg:oauth:2.0:oob') {
			$this->redirectToClient($request['redirect_uri'], ['code' => $token['code'], 'state' => $request['state']]);
		}

		self::$oauth_code = $token['code'];
	}

	protected function content(array $request = []): string
	{
		if (empty(self::$oauth_code)) {
			return '';
		}

		return DI::l10n()->t('Please copy the following authentication code into your application and close this window: %s', self::$oauth_code);
	}

	/**
	 * Reports an OAuth error to the client, per RFC 6749 4.1.2.1: by redirecting to its (already validated)
	 * redirect_uri with "error"/"error_description"/"state" appended, or as a JSON error if that isn't possible
	 * because the client requested the out-of-band flow.
	 * Anonymous visitors get the JSON error as well, since any registered application could otherwise use this
	 * to redirect them to an arbitrary site, see RFC 9700 4.11.2.
	 */
	private function authorizeError(array $request, int $uid, string $error, string $error_description): never
	{
		if ($request['redirect_uri'] === 'urn:ietf:wg:oauth:2.0:oob' || empty($uid)) {
			$this->logAndJsonError(400, $this->errorFactory->BadRequest($error, $error_description));
		}

		$this->redirectToClient($request['redirect_uri'], ['error' => $error, 'error_description' => $error_description, 'state' => $request['state']]);
	}

	/**
	 * Redirects to the given client redirect_uri, appending the parameters to an already existing query.
	 * Empty parameters are dropped, "state" is only returned when the client sent it (RFC 6749 4.1.2).
	 */
	private function redirectToClient(string $redirect_uri, array $params): never
	{
		$this->appHelper->redirect($redirect_uri . (str_contains($redirect_uri, '?') ? '&' : '?') . http_build_query(array_filter($params, fn ($value): bool => $value !== '')));
	}
}
