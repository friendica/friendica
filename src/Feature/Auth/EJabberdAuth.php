<?php

/*
 * SPDX-FileCopyrightText: Dalibor Karlovic, The Friendica project
 *
 * SPDX-License-Identifier: GPL-2.0-only
 *
 * Originally written for joomla by Dalibor Karlovic <dado@krizevci.info>
 * modified for Friendica by Michael Vogel <icarus@dabo.de>
 * published under GPL
 */

declare(strict_types=1);

namespace Friendica\Feature\Auth;

use Friendica\Base\App\BaseURL;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Database\Database;
use Friendica\Domain\User\User;
use Friendica\Base\Network\HTTPClient\Capability\ICanHandleHttpResponses;
use Friendica\Base\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Base\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Handles user existence checks and password authentication for the ejabberd external auth protocol.
 *
 * This class contains only business logic and has no knowledge of the binary wire protocol,
 * I/O streams, or the console command lifecycle. It is intentionally thin and fully injectable
 * so it can be unit-tested in isolation.
 */
class EJabberdAuth
{
	/** @var int HTTP status code that indicates success for the remote checks */
	private const HTTP_OK = 200;

	/** @var int Default timeout in seconds for outgoing HTTP requests */
	private const DEFAULT_HTTP_TIMEOUT = 5;

	/** @var int Lower bound of the timeout, 0 would disable it in the HTTP client */
	private const MIN_HTTP_TIMEOUT = 1;

	/** @var int Upper bound of the timeout, ejabberd aborts an extauth call after 30 s */
	private const MAX_HTTP_TIMEOUT = 25;

	/** @var array Only accounts that may log in count as XMPP users */
	private const ACTIVE_USER_CONDITION = [
		'blocked'         => false,
		'account_removed' => false,
		'account_expired' => false,
		'verified'        => true,
	];

	public function __construct(
		private readonly IManageConfigValues $config,
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly Database $dba,
		private readonly BaseURL $baseURL,
		private readonly ICanSendHttpRequests $httpClient,
		private readonly LoggerInterface $logger,
	) {}

	/**
	 * Returns whether the underlying database connection is still alive.
	 *
	 * The long-running daemon uses this to detect a dropped connection: without a database
	 * every authentication would silently fail (look like a wrong password), so the daemon
	 * should rather quit and let ejabberd respawn a fresh worker.
	 */
	public function isConnected(): bool
	{
		return $this->dba->isConnected();
	}

	/**
	 * Returns true if the user exists on the given server.
	 *
	 * Checks the local database when the server matches the configured base URL,
	 * then falls back to a remote /noscrape lookup.
	 */
	public function isUser(string $username, string $server): bool
	{
		$username = $this->normaliseNick($username);

		// For our own host the local database is authoritative: a missing user is simply
		// unknown. We deliberately do NOT fall back to a remote lookup against ourselves,
		// which would be a wasted HTTP round-trip on every check (ejabberd calls isuser a lot).
		if ($this->baseURL->getHost() === $server) {
			return $this->getActiveUid($username) > 0;
		}

		return $this->checkUserRemote($username, $server);
	}

	/**
	 * Returns true if the supplied password is correct for the given user on the given server.
	 *
	 * For the local server: tries the primary password, then a per-user XMPP application password.
	 * For remote servers: falls back to an HTTP credential check.
	 */
	public function authenticate(string $username, string $server, string $password): bool
	{
		$username = $this->normaliseNick($username);

		if ($this->baseURL->getHost() === $server) {
			return $this->authenticateLocal($username, $password);
		}

		return $this->checkCredentialsRemote($server, $username, $password);
	}

	/**
	 * Normalizes a nick: replaces the ejabberd %-escapes back to their original characters
	 * and lowercases the result to match Friendica's stored nickname format.
	 * "%20" → " ", "(a)" → "@"
	 */
	private function normaliseNick(string $nick): string
	{
		return strtolower(str_replace(['%20', '(a)'], [' ', '@'], $nick));
	}

	private function authenticateLocal(string $username, string $password): bool
	{
		try {
			User::getIdFromPasswordAuthentication($username, $password, true);
			return true;
		} catch (ForbiddenException) {
			// User exists but primary password was wrong — try the per-user XMPP password.
			return $this->checkXmppPassword($username, $password);
		} catch (Throwable) {
			return false;
		}
	}

	private function checkXmppPassword(string $username, string $password): bool
	{
		$uid = $this->getActiveUid($username);
		if ($uid === 0 || $password === '') {
			return false;
		}

		// pConfig wraps any "password" key in a ParagonIE HiddenString to keep it out of logs,
		// so we must cast to string before comparing. A missing or empty value never matches.
		$xmppPassword = (string) $this->pConfig->get($uid, 'xmpp', 'password', null, true);
		if ($xmppPassword === '') {
			return false;
		}

		return hash_equals($xmppPassword, $password);
	}

	/**
	 * Returns the uid of a local account that may log in, or 0.
	 */
	private function getActiveUid(string $nickname): int
	{
		$user = $this->dba->selectFirst('user', ['uid'], array_merge(['nickname' => $nickname], self::ACTIVE_USER_CONDITION));

		return (int) ($user['uid'] ?? 0);
	}

	/**
	 * Checks whether a user exists on a remote Friendica server via the /noscrape endpoint.
	 */
	private function checkUserRemote(string $user, string $host): bool
	{
		try {
			$result = $this->httpClient->get(
				'https://' . $host . '/noscrape/' . $user,
				HttpClientAccept::JSON,
				$this->httpOptions(),
			);
		} catch (Throwable $exception) {
			$this->logger->notice('External user check failed.', ['user' => $user, 'host' => $host, 'error' => $exception->getMessage()]);
			return false;
		}

		$this->logger->info('External user check.', ['user' => $user, 'host' => $host, 'code' => $result->getReturnCode(), 'redirect' => $result->isRedirectUrl()]);

		if (!$this->isPlainOk($result)) {
			return false;
		}

		$json = @json_decode($result->getBodyString());
		return is_object($json) && isset($json->nick) && $json->nick === $user;
	}

	/**
	 * Verifies credentials against a remote Friendica server via the Mastodon-compatible
	 * verify_credentials endpoint.
	 */
	private function checkCredentialsRemote(string $host, string $user, string $password): bool
	{
		try {
			$result = $this->httpClient->head(
				'https://' . $host . '/api/account/verify_credentials.json?skip_status=true',
				$this->httpOptions([HttpClientOptions::AUTH => [$user, $password]]),
			);
		} catch (Throwable $exception) {
			$this->logger->notice('External credential check failed.', ['user' => $user, 'host' => $host, 'error' => $exception->getMessage()]);
			return false;
		}

		$this->logger->info('External credential check.', ['user' => $user, 'host' => $host, 'code' => $result->getReturnCode(), 'redirect' => $result->isRedirectUrl()]);

		return $this->isPlainOk($result);
	}

	/**
	 * A redirected request never counts: a login page or homepage behind the redirect would answer 200 for any password.
	 */
	private function isPlainOk(ICanHandleHttpResponses $result): bool
	{
		return $result->isSuccess() && !$result->isRedirectUrl() && (int) $result->getReturnCode() === self::HTTP_OK;
	}

	/**
	 * Builds the HTTP client options shared by every remote check: the contact-verifier
	 * user agent and the bounded timeout (the single source for both). Any extra options,
	 * e.g. basic-auth credentials, are merged on top.
	 *
	 * The timeout must stay well below ejabberd's own extauth call timeout (~30 s) so that a
	 * slow remote host cannot keep a pooled auth worker busy long enough to be orphaned by
	 * the ejabberd supervisor.
	 *
	 * @param array $extra additional HttpClientOptions to merge in
	 */
	private function httpOptions(array $extra = []): array
	{
		return [
			HttpClientOptions::REQUEST => HttpClientRequest::CONTACTVERIFIER,
			HttpClientOptions::TIMEOUT => max(self::MIN_HTTP_TIMEOUT, min(self::MAX_HTTP_TIMEOUT, (int) $this->config->get('jabber', 'auth_http_timeout', self::DEFAULT_HTTP_TIMEOUT))),
		] + $extra;
	}
}
