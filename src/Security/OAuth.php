<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Security;

use Friendica\Core\Worker;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\User;
use Friendica\Module\BaseApi;
use Friendica\Util\DateTimeFormat;

/**
 * OAuth Server
 */
class OAuth
{
	/**
	 * @var bool|int
	 */
	protected static $current_user_id = 0;
	/**
	 * @var array
	 */
	protected static $current_token = [];

	/**
	 * Get current user id, returns 0 if not logged in.
	 * A token that only grants the "profile" scope doesn't log in the user, use the token to get the user id.
	 *
	 * @return int User ID
	 */
	public static function getCurrentUserID()
	{
		if (empty(self::$current_user_id)) {
			$token = self::getCurrentApplicationToken();
			if (!empty($token['uid']) && self::grantsMoreThanProfile($token)) {
				self::$current_user_id = $token['uid'];
			} else {
				self::$current_user_id = 0;
			}
		}

		return (int) self::$current_user_id;
	}

	/**
	 * Get current application token
	 *
	 * @return array token
	 */
	public static function getCurrentApplicationToken()
	{
		if (empty(self::$current_token)) {
			self::$current_token = self::getTokenByBearer();
		}

		return self::$current_token;
	}

	/**
	 * Get the user token via the Bearer token
	 *
	 * @return array User Token
	 */
	private static function getTokenByBearer()
	{
		$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

		if (empty($authorization)) {
			// workaround for HTTP-auth in CGI mode
			$authorization = $_SERVER['REDIRECT_REMOTE_USER'] ?? '';
		}

		if (!str_starts_with((string) $authorization, 'Bearer ')) {
			return [];
		}

		$condition = ['access_token' => trim(substr((string) $authorization, 7))];

		$token = DBA::selectFirst('application-view', ['uid', 'id', 'name', 'website', 'created_at', 'scopes', 'read', 'write', 'follow', 'push'], $condition);
		if (!DBA::isResult($token)) {
			DI::logger()->notice('Token not found', $condition);
			return [];
		}
		$token[BaseApi::SCOPE_PROFILE] = self::grantsProfile($token);
		DI::logger()->debug('Token found', $token);

		$user = User::getById($token['uid'], ['uid', 'parent-uid', 'last-activity', 'login_date']);
		if (!empty($user)) {
			User::updateLastActivity($user, false);
		}

		// Regularly update suggestions
		if (Contact\Relation::areSuggestionsOutdated($token['uid'])) {
			Worker::add(Worker::PRIORITY_MEDIUM, 'UpdateSuggestions', $token['uid']);
		}

		return $token;
	}

	/**
	 * Get the application record via the provided request header fields
	 *
	 * @param string $client_id
	 * @param string $client_secret
	 * @param string $redirect_uri
	 * @return array application record
	 */
	public static function getApplication(string $client_id, string $client_secret, string $redirect_uri)
	{
		// The query part isn't part of the registered URI, it is only compared without it
		$redirect_uri = explode('?', $redirect_uri, 2)[0];
		if ($redirect_uri === '') {
			DI::logger()->warning('Empty redirection uri', ['client_id' => $client_id]);
			return [];
		}

		$condition = ['client_id' => $client_id];
		if (!empty($client_secret)) {
			$condition['client_secret'] = $client_secret;
		}

		$condition = DBA::mergeConditions($condition, ["`redirect_uri` LIKE ?", '%' . $redirect_uri . '%']);

		$application = DBA::selectFirst('application', [], $condition);
		if (!DBA::isResult($application)) {
			DI::logger()->warning('Application not found', $condition);
			return [];
		}

		if (!in_array($redirect_uri, self::parseRedirectUris($application['redirect_uri']), true)) {
			DI::logger()->warning('Redirection uri does not match', ['redirect_uri' => $redirect_uri, 'application-redirect_uri' => $application['redirect_uri']]);
			return [];
		}

		return $application;
	}

	/**
	 * Get the application record via its client credentials, without checking a redirect URI.
	 * This is used for grants that don't involve a redirection, like "client_credentials".
	 *
	 * @param string $client_id
	 * @param string $client_secret
	 * @return array application record, empty if the credentials are invalid
	 */
	public static function getApplicationByCredentials(string $client_id, string $client_secret): array
	{
		if ($client_id === '' || $client_secret === '') {
			return [];
		}

		return DBA::selectFirst('application', [], ['client_id' => $client_id, 'client_secret' => $client_secret]) ?: [];
	}

	/**
	 * Splits the stored list of redirect URIs of an application.
	 * Multiple URIs are stored separated by spaces, older entries could be separated by new lines as well.
	 *
	 * @param string $redirect_uri Stored value of the "redirect_uri" field
	 * @return string[]
	 */
	public static function parseRedirectUris(string $redirect_uri): array
	{
		return preg_split('/\s+/', trim($redirect_uri), -1, PREG_SPLIT_NO_EMPTY);
	}

	/**
	 * Returns the supported scopes from the given list of scopes.
	 * Granular scopes like "write:follows" are kept, they are supported via the part before the colon.
	 * The scope "profile" has no granular scopes.
	 * Unknown scopes like "admin:read" are dropped.
	 *
	 * @param string $scope List of scopes, separated by whitespace
	 * @return string[]
	 */
	public static function parseScopes(string $scope): array
	{
		$supported = [BaseApi::SCOPE_READ, BaseApi::SCOPE_WRITE, BaseApi::SCOPE_FOLLOW, BaseApi::SCOPE_PUSH];

		$scopes = [];
		foreach (preg_split('/\s+/', trim($scope), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
			if (strtolower($entry) === BaseApi::SCOPE_PROFILE || in_array(strtolower(explode(':', $entry, 2)[0]), $supported, true)) {
				$scopes[] = $entry;
			}
		}
		return array_values(array_unique($scopes));
	}

	/**
	 * Returns the scope flags that are contained in the given list of scopes.
	 * The flags are stored in the fields with the same name, "profile" has no such field, see hasProfileScope().
	 *
	 * @param string $scope List of scopes, separated by whitespace
	 * @return array<string, bool> Flag per scope, indexed by the scope name
	 */
	public static function getScopeFlags(string $scope): array
	{
		$flags = [BaseApi::SCOPE_READ => false, BaseApi::SCOPE_WRITE => false, BaseApi::SCOPE_FOLLOW => false, BaseApi::SCOPE_PUSH => false];
		foreach (self::parseScopes($scope) as $entry) {
			$name = strtolower(explode(':', $entry, 2)[0]);
			if (isset($flags[$name])) {
				$flags[$name] = true;
			}
		}
		return $flags;
	}

	/**
	 * Checks if the given list of scopes contains the "profile" scope
	 *
	 * @param string $scope List of scopes, separated by whitespace
	 */
	public static function hasProfileScope(string $scope): bool
	{
		return in_array(BaseApi::SCOPE_PROFILE, array_map(strtolower(...), self::parseScopes($scope)), true);
	}

	/**
	 * Checks if the given token or application grants the "profile" scope, which is a part of "read"
	 */
	private static function grantsProfile(array $record): bool
	{
		return !empty($record[BaseApi::SCOPE_READ]) || self::hasProfileScope($record['scopes'] ?? '');
	}

	/**
	 * Checks if the given token grants at least one of the scopes that are stored as flags
	 */
	private static function grantsMoreThanProfile(array $token): bool
	{
		return !empty($token[BaseApi::SCOPE_READ]) || !empty($token[BaseApi::SCOPE_WRITE]) || !empty($token[BaseApi::SCOPE_FOLLOW]) || !empty($token[BaseApi::SCOPE_PUSH]);
	}

	/**
	 * Checks if the given token or application grants all of the requested scopes
	 *
	 * @param array  $record Token or application record
	 * @param string $scope  Requested scopes, separated by spaces
	 * @return bool
	 */
	public static function isScopeGranted(array $record, string $scope): bool
	{
		foreach (self::getScopeFlags($scope) as $name => $requested) {
			if ($requested && empty($record[$name])) {
				return false;
			}
		}
		return !self::hasProfileScope($scope) || self::grantsProfile($record);
	}

	/**
	 * Fetch the token for the given application and user
	 *
	 * @param array $application
	 * @param integer $uid
	 * @return array application record
	 */
	public static function getTokenForUser(array $application, int $uid)
	{
		return DBA::selectFirst('application-token', [], ['application-id' => $application['id'], 'uid' => $uid]);
	}

	/**
	 * Create and fetch an token for the application and user
	 *
	 * @param array   $application
	 * @param integer $uid
	 * @param string  $scope
	 * @return array application record
	 */
	public static function createTokenForUser(array $application, int $uid, string $scope)
	{
		// The token must not grant more than the scopes that had been registered for the application
		if (!self::isScopeGranted($application, $scope)) {
			DI::logger()->warning('Requested token scope is not allowed for the application', ['scope' => $scope, 'application' => $application['id'], 'uid' => $uid]);
			return [];
		}

		$token = DBA::selectFirst('application-token', [], ['application-id' => $application['id'], 'uid' => $uid]);
		if ($token) {
			DI::logger()->info('Found existing user token.', ['application' => $application, 'uid' => $uid]);
			$access_token = $token['access_token'];
		} else {
			DI::logger()->info('Create new user token.', ['application' => $application, 'uid' => $uid]);
			$access_token = bin2hex(random_bytes(32));
		}

		// Every authorization gets a new code, so that a previously issued code can't be used again
		$fields = array_merge([
			'application-id' => $application['id'],
			'uid'            => $uid,
			'code'           => bin2hex(random_bytes(32)),
			'access_token'   => $access_token,
			'scopes'         => $scope,
			'created_at'     => DateTimeFormat::utcNow(),
		], self::getScopeFlags($scope));

		if (!DBA::insert('application-token', $fields, Database::INSERT_UPDATE)) {
			return [];
		}

		return DBA::selectFirst('application-token', [], ['application-id' => $application['id'], 'uid' => $uid]);
	}

	/**
	 * Exchanges an authorization code for the token it was issued for.
	 * The code is only accepted within five minutes after its creation and only once.
	 *
	 * @param array  $application Application record
	 * @param string $code        Authorization code
	 * @return array Token record, empty if the code is unknown, expired or had already been used
	 */
	public static function redeemCode(array $application, string $code): array
	{
		if ($code === '') {
			return [];
		}

		$condition = [
			"`id` = ? AND `code` = ? AND `created_at` > ?",
			$application['id'], $code, DateTimeFormat::utc('now - 5 minutes'),
		];

		$token = DBA::selectFirst('application-view', ['access_token', 'created_at', 'uid', 'scopes'], $condition);
		if (!DBA::isResult($token)) {
			return [];
		}

		// The condition contains the code, so only one of several concurrent requests can redeem it
		if (!DBA::update('application-token', ['code' => ''], ['application-id' => $application['id'], 'uid' => $token['uid'], 'code' => $code]) || DBA::affectedRows() === 0) {
			return [];
		}

		return $token;
	}

	/**
	 * Revokes an access token of the given client
	 *
	 * @param string $client_id
	 * @param string $client_secret
	 * @param string $access_token Token to be revoked
	 * @return bool false if the client credentials are invalid
	 */
	public static function revokeToken(string $client_id, string $client_secret, string $access_token): bool
	{
		$application = self::getApplicationByCredentials($client_id, $client_secret);
		if (empty($application)) {
			return false;
		}

		// Revocation is idempotent, see RFC 7009 section 2.2: revoking an unknown or already revoked token isn't an error.
		DBA::delete('application-token', ['application-id' => $application['id'], 'access_token' => $access_token]);
		return true;
	}
}
