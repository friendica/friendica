<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Auth;

use Exception;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\Mode;
use Friendica\Base\App\Request;
use Friendica\Base\App\AppHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Event\LoggedInEvent;
use Friendica\Base\System\System;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\User\User;
use Friendica\Feature\Auth\TwoFactor\Repository\TrustedBrowser;
use Friendica\Base\Util\Network;
use LightOpenID;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Queue\Worker;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\FoundException;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\MovedPermanentlyException;
use Friendica\Domain\Contact\Relation;
use Friendica\Base\Network\HTTPException\TemporaryRedirectException;

/**
 * Handle Authentication, Session and Cookies
 */
class Authentication
{
	/** @var string */
	private $remoteAddress;

	/**
	 * Sets the X-Account-Management-Status header
	 *
	 * mainly extracted to make it overridable for tests
	 *
	 * @param array $user_record
	 */
	protected function setXAccMgmtStatusHeader(array $user_record)
	{
		header('X-Account-Management-Status: active; name="' . $user_record['username'] . '"; id="' . $user_record['nickname'] . '"');
	}

	/**
	 * Authentication constructor.
	 *
	 * @param IManageConfigValues         $config
	 * @param Mode                        $mode
	 * @param BaseURL                     $baseUrl
	 * @param L10n                        $l10n
	 * @param Database                    $dba
	 * @param LoggerInterface             $logger
	 * @param Cookie                      $cookie
	 * @param IHandleUserSessions         $session
	 * @param IManagePersonalConfigValues $pConfig
	 * @param Request                     $request
	 */
	public function __construct(
		private readonly IManageConfigValues $config,
		private readonly Mode $mode,
		private readonly BaseURL $baseUrl,
		private readonly L10n $l10n,
		private readonly Database $dba,
		private readonly LoggerInterface $logger,
		private readonly Cookie $cookie,
		private readonly IHandleUserSessions $session,
		private readonly IManagePersonalConfigValues $pConfig,
		private readonly AppHelper $appHelper,
		Request $request,
	) {
		$this->remoteAddress = $request->getRemoteAddress();
	}

	/**
	 * Tries to auth the user from the cookie or session
	 *
	 * @throws InternalServerErrorException In case of Friendica internal exceptions
	 * @throws Exception In case of general exceptions (like SQL Grammar)
	 */
	public function withSession()
	{
		// When the "Friendica" cookie is set, take the value to authenticate and renew the cookie.
		if ($this->cookie->get('uid')) {
			$user = $this->dba->selectFirst(
				'user',
				[],
				[
					'uid'             => $this->cookie->get('uid'),
					'blocked'         => false,
					'account_expired' => false,
					'account_removed' => false,
					'verified'        => true,
				],
			);
			if ($this->dba->isResult($user)) {
				if (!$this->cookie->comparePrivateDataHash(
					$this->cookie->get('hash'),
					$user['password'] ?? '',
					$user['prvkey']   ?? '',
				)
				) {
					$this->logger->notice("Hash doesn't fit.", ['user' => $this->cookie->get('uid')]);
					$this->session->clear();
					$this->cookie->clear();
					$this->baseUrl->redirect();
				}

				// Renew the cookie
				$this->cookie->send();

				// Do the authentication if not done by now
				if (!$this->session->isAuthenticated()) {
					$this->setForUser($user);

					if ($this->config->get('system', 'paranoia')) {
						$this->session->set('addr', $this->cookie->get('ip'));
					}
				} else {
					User::updateLastActivity($user, false);
				}
			}
		}

		if ($this->session->isVisitor()) {
			$contact = $this->dba->selectFirst('contact', ['id'], ['id' => $this->session->get('visitor_id')]);
			if ($this->dba->isResult($contact)) {
				$this->appHelper->setContactId($contact['id']);
			}
		}

		if ($this->session->isAuthenticated()) {
			// already logged in user returning
			$check = $this->config->get('system', 'paranoia');
			// extra paranoia - if the IP changed, log them out
			if ($check && ($this->session->get('addr') != $this->remoteAddress)) {
				$this->logger->notice(
					'Session address changed. Paranoid setting in effect, blocking session. ',
					[
						'addr'        => $this->session->get('addr'),
						'remote_addr' => $this->remoteAddress,
					],
				);
				$this->session->clear();
				$this->baseUrl->redirect();
			}

			$user = $this->dba->selectFirst(
				'user',
				[],
				[
					'uid'             => $this->session->get('uid'),
					'blocked'         => false,
					'account_expired' => false,
					'account_removed' => false,
					'verified'        => true,
				],
			);
			if (!$this->dba->isResult($user)) {
				$this->session->clear();
				$this->baseUrl->redirect();
			}

			// The password was changed after this session has been started
			if ((string) $this->session->get(User::PASSWORD_GENERATION) !== (string) $this->pConfig->get($user['uid'], 'system', User::PASSWORD_GENERATION)) {
				$this->logger->notice('Session ended by a password change.', ['user' => $user['uid']]);
				$this->session->clear();
				$this->baseUrl->redirect();
			}

			$this->setForUser($user);
		}
	}

	/**
	 * Attempts to authenticate using OpenId
	 *
	 * @param string $openid_url OpenID URL string
	 * @param bool   $remember   Whether to set the session remember flag
	 *
	 * @throws InternalServerErrorException In case of Friendica internal exceptions
	 */
	public function withOpenId(string $openid_url, bool $remember)
	{
		$noid = $this->config->get('system', 'no_openid');

		// if it's an email address or doesn't resolve to a URL, fail.
		if ($noid || strpos($openid_url, '@') || !Network::isUrlValid($openid_url)) {
			DI::sysmsg()->addNotice($this->l10n->t('Login failed.'));
			$this->baseUrl->redirect();
		}

		// Otherwise it's probably an openid.
		try {
			$openid = new LightOpenID($this->baseUrl->getHost());
			/** @phpstan-ignore-next-line $openid->identity is private, but will be set via magic setter */
			$openid->identity = $openid_url;
			$this->session->set('openid', $openid_url);
			$this->session->set('remember', $remember);
			$openid->returnUrl = $this->baseUrl . '/openid';
			$openid->optional  = ['namePerson/friendly', 'contact/email', 'namePerson', 'namePerson/first', 'media/image/aspect11', 'media/image/default'];
			System::externalRedirect($openid->authUrl());
		} catch (Exception $e) {
			DI::sysmsg()->addNotice($this->l10n->t('We encountered a problem while logging in with the OpenID you provided. Please check the correct spelling of the ID.') . '<br /><br >' . $this->l10n->t('The error message was:') . ' ' . $e->getMessage());
		}
	}

	/**
	 * Attempts to authenticate using login/password
	 *
	 * @param string $username
	 * @param string $password    Clear password
	 * @param bool   $remember    Whether to set the session remember flag
	 * @param string $return_path The relative path to redirect the user to after authentication
	 *
	 * @throws ForbiddenException
	 * @throws FoundException
	 * @throws InternalServerErrorException In case of Friendica internal exceptions
	 * @throws MovedPermanentlyException
	 * @throws TemporaryRedirectException
	 */
	public function withPassword(string $username, string $password, bool $remember, string $return_path = '')
	{
		$record = null;

		try {
			$record = $this->dba->selectFirst(
				'user',
				[],
				['uid' => User::getIdFromPasswordAuthentication($username, $password, false, true)],
			);
		} catch (Exception) {
			$this->logger->warning('authenticate: failed login attempt', ['action' => 'login', 'username' => $username, 'ip' => $this->remoteAddress]);
			DI::sysmsg()->addNotice($this->l10n->t('Login failed. Please check your credentials.'));
			$this->baseUrl->redirect();
		}

		$this->completeLogin($record, $username, $remember, $return_path, strlen($password) > 72);
	}

	/**
	 * Attempts to authenticate using a verified one time code that was sent by e-mail
	 *
	 * The caller has to make sure that the code is valid.
	 *
	 * @param int    $uid         The user id the code was issued for
	 * @param bool   $remember    Whether to set the session remember flag
	 * @param string $return_path The relative path to redirect the user to after authentication
	 *
	 * @throws ForbiddenException
	 * @throws FoundException
	 * @throws InternalServerErrorException In case of Friendica internal exceptions
	 * @throws MovedPermanentlyException
	 * @throws TemporaryRedirectException
	 */
	public function withLoginCode(int $uid, bool $remember, string $return_path = ''): void
	{
		// Like in the password login, don't keep anything (like a 2FA verification) from a previous session
		$this->session->clear();

		$record = $this->dba->selectFirst('user', [], [
			'uid'             => $uid,
			'verified'        => true,
			'account_expired' => false,
			'account_removed' => false,
		]);
		if (!$this->dba->isResult($record)) {
			$this->logger->warning('authenticate: login code for unknown user', ['action' => 'login', 'uid' => $uid, 'ip' => $this->remoteAddress]);
			DI::sysmsg()->addNotice($this->l10n->t('Login failed.'));
			$this->baseUrl->redirect();
		}

		$this->completeLogin($record, $record['nickname'], $remember, $return_path, false);
	}

	/**
	 * Logs in an already verified user record
	 *
	 * @param array  $record       The "user" record
	 * @param string $username     Name used for logging
	 * @param bool   $remember     Whether to set the session remember flag
	 * @param string $return_path  The relative path to redirect the user to after authentication
	 * @param bool   $password_long Whether the used password exceeds the length limit of the hash
	 */
	private function completeLogin(array $record, string $username, bool $remember, string $return_path, bool $password_long): void
	{
		if ($record['blocked']) {
			$this->logger->warning('authenticate: user is blocked', ['action' => 'login', 'username' => $username, 'ip' => $this->remoteAddress]);
			DI::sysmsg()->addNotice($this->l10n->t('Login failed because your account is blocked.'));
			$this->baseUrl->redirect();
		}

		if (!$remember) {
			$trusted = $this->cookie->get('2fa_cookie_hash') ?? null;
			$this->cookie->clear();
			if ($trusted) {
				$this->cookie->set('2fa_cookie_hash', $trusted);
			}
		}

		// if we haven't failed up this point, log them in.
		$this->session->set('remember', $remember);

		$openid_identity = $this->session->get('openid_identity');
		$openid_server   = $this->session->get('openid_server');

		if (!empty($openid_identity) || !empty($openid_server)) {
			$this->dba->update('user', ['openid' => $openid_identity, 'openidserver' => $openid_server], ['uid' => $record['uid']]);
		}

		/**
		 * @see User::getPasswordRegExp()
		 */
		/** @phpstan-ignore identical.alwaysTrue(value of PASSWORD_DEFAULT will be change in a future PHP version) */
		if (PASSWORD_DEFAULT === PASSWORD_BCRYPT && $password_long) {
			$return_path = '/security/password_too_long?' . http_build_query(['return_path' => $return_path]);
		}

		$this->setForUser($record, true, true);

		$this->baseUrl->redirect($return_path);
	}

	/**
	 * Sets the provided user's authenticated session
	 *
	 * @param array $user_record The current "user" record
	 * @param bool  $login_initial
	 * @param bool  $interactive
	 * @param bool  $refresh_login
	 *
	 * @throws FoundException
	 * @throws MovedPermanentlyException
	 * @throws TemporaryRedirectException
	 * @throws ForbiddenException
	 *
	 * @throws InternalServerErrorException In case of Friendica specific exceptions
	 *
	 */
	public function setForUser(array $user_record, bool $login_initial = false, bool $interactive = false, bool $refresh_login = true)
	{
		$my_url = $this->baseUrl . '/profile/' . $user_record['nickname'];

		// The privilege level of this session changes here, so an id handed out
		// before this point must not stay valid. Sessions that are only being
		// restored from a cookie or an API credential keep their id.
		if ($login_initial) {
			$this->session->regenerateId();
		}

		// Sessions that are already running keep the value they started with until withSession() compares it
		if ($login_initial || !$this->session->isAuthenticated()) {
			$this->session->set(User::PASSWORD_GENERATION, $this->pConfig->get($user_record['uid'], 'system', User::PASSWORD_GENERATION));
		}

		$this->session->setMultiple([
			'uid'           => $user_record['uid'],
			'theme'         => $user_record['theme'],
			'mobile-theme'  => $this->pConfig->get($user_record['uid'], 'system', 'mobile_theme'),
			'authenticated' => 1,
			'page_flags'    => $user_record['page-flags'],
			'my_url'        => $my_url,
			'my_address'    => $user_record['nickname'] . '@' . substr($this->baseUrl, strpos($this->baseUrl, '://') + 3),
			'addr'          => $this->remoteAddress,
			'nickname'      => $user_record['nickname'],
		]);

		$this->session->setVisitorsContacts($my_url);

		$member_since = strtotime((string) $user_record['register_date']);
		$this->session->set('new_member', time() < ($member_since + (60 * 60 * 24 * 14)));

		if (strlen((string) $user_record['timezone'])) {
			$this->appHelper->setTimeZone($user_record['timezone']);
			$this->session->set('timezone', $user_record['timezone']);
		}

		$contact = $this->dba->selectFirst('contact', ['id'], ['uid' => $user_record['uid'], 'self' => true]);
		if ($this->dba->isResult($contact)) {
			$this->appHelper->setContactId($contact['id']);
			$this->session->set('cid', $contact['id']);
		}

		$this->setXAccMgmtStatusHeader($user_record);

		User::updateLastActivity($user_record, $refresh_login);

		if ($login_initial) {
			// Regularly update suggestions
			if (Relation::areSuggestionsOutdated($user_record['uid'])) {
				Worker::add(Worker::PRIORITY_MEDIUM, 'UpdateSuggestions', $user_record['uid']);
			}
		}

		if ($login_initial) {
			/*
			 * If the user specified to remember the authentication, then set a cookie
			 * that expires after one week (the default is when the browser is closed).
			 * The cookie will be renewed automatically.
			 * The week ensures that sessions will expire after some inactivity.
			 */
			if ($this->session->get('remember')) {
				$this->logger->info('Injecting cookie for remembered user ' . $user_record['nickname']);
				$this->cookie->setMultiple([
					'uid'  => $user_record['uid'],
					'hash' => $this->cookie->hashPrivateData($user_record['password'], $user_record['prvkey']),
				]);
				$this->session->remove('remember');
			}
		}

		$this->redirectForTwoFactorAuthentication($user_record['uid']);

		if ($interactive) {
			if ($user_record['login_date'] <= DBA::NULL_DATETIME) {
				DI::sysmsg()->addInfo($this->l10n->t('Welcome %s', $user_record['username']));
				DI::sysmsg()->addInfo($this->l10n->t('Please upload a profile photo.'));
				$this->baseUrl->redirect('settings/profile/photo/new');
			}
		}

		if ($login_initial) {
			DI::eventDispatcher()->dispatch(new LoggedInEvent($user_record));
		}
	}

	/**
	 * Decides whether to redirect the user to two-factor authentication.
	 * All return calls in this method skip two-factor authentication
	 *
	 * @param int $uid The User Identified
	 *
	 * @throws ForbiddenException In case the two factor authentication is forbidden (e.g. for AJAX calls)
	 * @throws InternalServerErrorException
	 */
	private function redirectForTwoFactorAuthentication(int $uid)
	{
		// Check user setting, if 2FA disabled return
		if (!$this->pConfig->get($uid, '2fa', 'verified')) {
			return;
		}

		// Check current path, if public or 2fa module return
		if (DI::args()->getArgc() > 0 && in_array(DI::args()->getArgv()[0], ['2fa', 'view', 'help', 'api', 'proxy', 'logout'])) {
			return;
		}

		// Case 1a: 2FA session already present: return
		if ($this->session->get('2fa')) {
			return;
		}

		// Case 1b: Check for trusted browser
		if ($this->cookie->get('2fa_cookie_hash')) {
			// Retrieve a trusted_browser model based on cookie hash
			$trustedBrowserRepository = new TrustedBrowser($this->dba, $this->logger);
			try {
				$trustedBrowser = $trustedBrowserRepository->selectOneByHash($this->cookie->get('2fa_cookie_hash'));
				// Verify record ownership
				if ($trustedBrowser->uid === $uid) {
					// Update last_used date
					$trustedBrowser->recordUse();

					// Save it to the database
					$trustedBrowserRepository->save($trustedBrowser);

					// Only use this entry, if its really trusted, otherwise just update the record and proceed
					if ($trustedBrowser->trusted) {
						// Set 2fa session key and return
						$this->session->set('2fa', true);

						return;
					}
				} else {
					// Invalid trusted cookie value, removing it
					$this->cookie->unset('trusted');
				}
			} catch (\Throwable) {
				// Local trusted browser record was probably removed by the user, we carry on with 2FA
			}
		}

		// Case 2: No valid 2FA session: redirect to code verification page
		if ($this->mode->isAjax()) {
			throw new ForbiddenException();
		} else {
			$this->baseUrl->redirect('2fa');
		}
	}

	/**
	 * Set the URL of an unauthenticated visitor
	 *
	 * @param string $url
	 * @return void
	 */
	public function setUnauthenticatedVisitor(string $url)
	{
		if (Strings::compareLink($this->session->get('visitor_home') ?: '', $url)) {
			return;
		}

		$this->session->set('my_url', $url);
		$this->session->set('authenticated', 0);

		$remote_contact = Contact::getByURL($url, false, ['subscribe']);
		if (!empty($remote_contact['subscribe'])) {
			$this->session->set('remote_comment', $remote_contact['subscribe']);
		}
	}
}
