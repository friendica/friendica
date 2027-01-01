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
	 * Get current user id, returns 0 if not logged in
	 *
	 * @return int User ID
	 */
	public static function getCurrentUserID()
	{
		if (empty(self::$current_user_id)) {
			$token = self::getCurrentApplicationToken();
			if (!empty($token['uid'])) {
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

		$token = DBA::selectFirst('application-view', ['uid', 'id', 'name', 'website', 'created_at', 'read', 'write', 'follow', 'push'], $condition);
		if (!DBA::isResult($token)) {
			DI::logger()->notice('Token not found', $condition);
			return [];
		}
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
		$condition = ['client_id' => $client_id];
		if (!empty($client_secret)) {
			$condition['client_secret'] = $client_secret;
		}

		if (!empty($redirect_uri)) {
			$redirect_uri = strtok($redirect_uri, '?');
			$condition    = DBA::mergeConditions($condition, ["`redirect_uri` LIKE ?", '%' . $redirect_uri . '%']);
		}

		$application = DBA::selectFirst('application', [], $condition);
		if (!DBA::isResult($application)) {
			DI::logger()->warning('Application not found', $condition);
			return [];
		}

		// The redirect_uri could contain several URI that are separated by spaces or new lines.
		$uris = explode(' ', str_replace(["\n", "\r", "\t"], ' ', $application['redirect_uri']));
		if (!in_array($redirect_uri, $uris)) {
			DI::logger()->warning('Redirection uri does not match', ['redirect_uri' => $redirect_uri, 'application-redirect_uri' => $application['redirect_uri']]);
			return [];
		}

		return $application;
	}

	/**
	 * Returns the supported scopes from the given list of scopes.
	 * Granular scopes like "write:follows" are kept, they are supported via the part before the colon.
	 * Unknown scopes like "profile" or "admin:read" are dropped.
	 *
	 * @param string $scope List of scopes, separated by whitespace
	 * @return string[]
	 */
	public static function parseScopes(string $scope): array
	{
		$supported = [BaseApi::SCOPE_READ, BaseApi::SCOPE_WRITE, BaseApi::SCOPE_FOLLOW, BaseApi::SCOPE_PUSH];

		$scopes = [];
		foreach (preg_split('/\s+/', trim($scope), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
			if (in_array(strtolower(explode(':', $entry, 2)[0]), $supported, true)) {
				$scopes[] = $entry;
			}
		}
		return array_values(array_unique($scopes));
	}

	/**
	 * Returns the scope flags that are contained in the given list of scopes
	 *
	 * @param string $scope List of scopes, separated by whitespace
	 * @return array<string, bool> Flag per scope, indexed by the scope name
	 */
	public static function getScopeFlags(string $scope): array
	{
		$flags = [BaseApi::SCOPE_READ => false, BaseApi::SCOPE_WRITE => false, BaseApi::SCOPE_FOLLOW => false, BaseApi::SCOPE_PUSH => false];
		foreach (self::parseScopes($scope) as $entry) {
			$flags[strtolower(explode(':', $entry, 2)[0])] = true;
		}
		return $flags;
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
		return true;
	}

	/**
	 * Check if an token for the application and user exists
	 *
	 * @param array $application
	 * @param integer $uid
	 * @return boolean
	 */
	public static function existsTokenForUser(array $application, int $uid)
	{
		return DBA::exists('application-token', ['application-id' => $application['id'], 'uid' => $uid]);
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

		// All clients of the user share this token, so a request for fewer scopes must not take away its rights.
		// Rights that exceed the registered scopes of the application are not kept.
		$flags = self::getScopeFlags($scope);
		if ($token && self::isScopeGranted($token, $scope)) {
			$rights = array_intersect_key($token, $flags);
			if (self::isScopeGranted($application, implode(' ', array_keys(array_filter($rights, boolval(...)))))) {
				$scope = $token['scopes'];
				$flags = $rights;
			}
		}

		// Every authorization gets a new code, so that a previously issued code can't be used again
		$fields = array_merge([
			'application-id' => $application['id'],
			'uid'            => $uid,
			'code'           => bin2hex(random_bytes(32)),
			'access_token'   => $access_token,
			'scopes'         => $scope,
			'created_at'     => DateTimeFormat::utcNow(),
		], $flags);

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
		if (trim($code) === '') {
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

		// The condition contains the code, so only one of several concurrent requests can redeem it.
		// The new value is random, since the database treats an empty value and a blank as equal.
		if (!DBA::update('application-token', ['code' => bin2hex(random_bytes(32))], ['application-id' => $application['id'], 'uid' => $token['uid'], 'code' => $code]) || DBA::affectedRows() === 0) {
			return [];
		}

		return $token;
	}
}
