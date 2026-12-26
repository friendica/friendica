<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Model;

use ErrorException;
use Exception;
use Friendica\App;
use Friendica\Content\Pager;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Search;
use Friendica\Core\Storage\Exception\StorageException;
use Friendica\Core\System;
use Friendica\Core\Worker;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Event\ArrayFilterEvent;
use Friendica\Module;
use Friendica\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Network\HTTPClient\Client\HttpClientOptions;
use Friendica\Network\HTTPClient\Client\HttpClientRequest;
use Friendica\Network\HTTPException;
use Friendica\Object\Image;
use Friendica\Protocol\Delivery;
use Friendica\Security\TwoFactor\Model\AppSpecificPassword;
use Friendica\Util\Crypto;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Images;
use Friendica\Util\Network;
use Friendica\Util\Proxy;
use Friendica\Util\Strings;
use ImagickException;
use LightOpenID;

/**
 * This class handles User related functions
 */
class User
{
	/**
	 * Page/profile types
	 *
	 * PAGE_FLAGS_NORMAL is a typical personal profile account
	 * PAGE_FLAGS_SOAPBOX automatically approves all friend requests as Contact::SHARING, (readonly)
	 * PAGE_FLAGS_COMMUNITY automatically approves all friend requests as Contact::SHARING, but with
	 *      write access to wall and comments (no email and not included in page owner's ACL lists)
	 * PAGE_FLAGS_FREELOVE automatically approves all friend requests as full friends (Contact::FRIEND).
	 *
	 * @{
	 */
	/** Personal config and session key of the random value that a password change renews */
	public const PASSWORD_GENERATION = 'password_generation';

	public const PAGE_FLAGS_NORMAL    = 0;
	public const PAGE_FLAGS_SOAPBOX   = 1;
	public const PAGE_FLAGS_COMMUNITY = 2;
	public const PAGE_FLAGS_FREELOVE  = 3;
	public const PAGE_FLAGS_BLOG      = 4;
	public const PAGE_FLAGS_PRVGROUP  = 5;
	public const PAGE_FLAGS_COMM_MAN  = 6;
	/**
	 * @}
	 */

	/**
	 * Account types
	 *
	 * ACCOUNT_TYPE_PERSON - the account belongs to a person
	 *	Associated page types: PAGE_FLAGS_NORMAL, PAGE_FLAGS_SOAPBOX, PAGE_FLAGS_FREELOVE
	 *
	 * ACCOUNT_TYPE_ORGANISATION - the account belongs to an organisation
	 *	Associated page type: PAGE_FLAGS_SOAPBOX
	 *
	 * ACCOUNT_TYPE_NEWS - the account is a news reflector
	 *	Associated page type: PAGE_FLAGS_SOAPBOX
	 *
	 * ACCOUNT_TYPE_COMMUNITY - the account is community group
	 *	Associated page types: PAGE_COMMUNITY, PAGE_FLAGS_PRVGROUP
	 *
	 * ACCOUNT_TYPE_RELAY - the account is a relay
	 *      This will only be assigned to contacts, not to user accounts
	 * @{
	 */
	public const ACCOUNT_TYPE_PERSON       = 0;
	public const ACCOUNT_TYPE_ORGANISATION = 1;
	public const ACCOUNT_TYPE_NEWS         = 2;
	public const ACCOUNT_TYPE_COMMUNITY    = 3;
	public const ACCOUNT_TYPE_RELAY        = 4;
	public const ACCOUNT_TYPE_DELETED      = 127;
	/**
	 * @}
	 */

	/**
	 * Account type value strings
	 *
	 * Used for drop-down select option values
	 * so as to not expose the database values
	 * @{
	 */
	public const PERSONAL = "personal";
	public const SOAPBOX  = "soapbox";
	public const LOVEALL  = "loveall";
	public const ORGPAGE  = "page";
	public const NEWSPAGE = "newspage";
	public const PUBGROUP = "group";
	public const RESGROUP = "group-restricted";
	public const PRIGROUP = "group-private";
	/**
	 * @}
	 */

	private static $owner;

	/**
	 * Returns the numeric account type by their string
	 *
	 * @param string $accounttype as string constant
	 * @return int|null Numeric account type - or null when not set
	 */
	public static function getAccountTypeByString(string $accounttype)
	{
		return match ($accounttype) {
			'person'       => self::ACCOUNT_TYPE_PERSON,
			'organisation' => self::ACCOUNT_TYPE_ORGANISATION,
			'news'         => self::ACCOUNT_TYPE_NEWS,
			'community'    => self::ACCOUNT_TYPE_COMMUNITY,
			'relay'        => self::ACCOUNT_TYPE_RELAY,
			default        => null,
		};
	}

	/**
	 * Get the Uri-Id of the system account
	 *
	 * @return integer
	 */
	public static function getSystemUriId(): int
	{
		$system = self::getSystemAccount();
		return $system['uri-id'] ?? 0;
	}

	/**
	 * Fetch the system account
	 *
	 * @return array system account
	 */
	public static function getSystemAccount(): array
	{
		$system = Contact::selectFirst([], ['self' => true, 'uid' => 0]);
		if (!DBA::isResult($system)) {
			$id     = self::createSystemAccount();
			$system = Contact::selectFirst([], ['self' => true, 'uid' => 0]);
			if (!DBA::isResult($system)) {
				DI::logger()->warning('System account not found.', ['id' => $id]);
				return [];
			}
		}

		self::repairSystemContact($system);

		$system['name']         = App::PLATFORM . " '" . App::CODENAME . "' " . App::VERSION . '-' . DB_UPDATE_VERSION;
		$system['uprvkey']      = $system['prvkey'];
		$system['upubkey']      = $system['pubkey'];
		$system['nickname']     = $system['nick'];
		$system['page-flags']   = self::PAGE_FLAGS_SOAPBOX;
		$system['account-type'] = $system['contact-type'];
		$system['guid']         = '';
		$system['picdate']      = '';
		$system['theme']        = '';
		$system['publish']      = false;
		$system['net-publish']  = false;
		$system['hide-friends'] = true;
		$system['hidewall']     = true;
		$system['prv_keywords'] = '';
		$system['pub_keywords'] = '';
		$system['address']      = '';
		$system['locality']     = '';
		$system['region']       = '';
		$system['postal-code']  = '';
		$system['country-name'] = '';
		$system['homepage']     = (string) DI::baseUrl();
		$system['dob']          = '0000-00-00';

		// Ensure that the user contains data
		$user = DBA::selectFirst('user', ['prvkey', 'guid', 'language'], ['uid' => 0]);
		if (empty($user['prvkey']) || empty($user['guid'])) {
			$fields = [
				'username'      => $system['name'],
				'nickname'      => $system['nick'],
				'register_date' => $system['created'],
				'pubkey'        => $system['pubkey'],
				'prvkey'        => $system['prvkey'],
				'guid'          => System::createUUID(),
				'verified'      => true,
				'page-flags'    => self::PAGE_FLAGS_SOAPBOX,
				'account-type'  => self::ACCOUNT_TYPE_RELAY,
			];

			DBA::update('user', $fields, ['uid' => 0]);

			$system['guid'] = $fields['guid'];
		} else {
			$system['guid']     = $user['guid'];
			$system['language'] = $user['language'];
		}

		return $system;
	}

	/**
	 * Fetch the contact fields of the system account that depend on the host name
	 *
	 * @param array $system System contact (needs at least the nick)
	 * @return array Fields, empty when the host name can't be detected
	 */
	private static function getSystemContactHostFields(array $system): array
	{
		$host = DI::baseUrl()->getHost();
		if (empty($host) || empty($system['nick'])) {
			DI::logger()->notice('Host name or actor name is missing, host dependent fields of the system contact are not filled.', ['host' => $host, 'nick' => $system['nick'] ?? '']);
			return [];
		}

		$url    = DI::baseUrl() . '/friendica';
		$avatar = Contact::getDefaultAvatar($system, Proxy::SIZE_SMALL);

		return [
			'addr'    => $system['nick'] . '@' . $host,
			'url'     => $url,
			'nurl'    => Strings::normaliseLink($url),
			'uri-id'  => ItemURI::getIdByURI($url),
			'baseurl' => (string) DI::baseUrl(),
			'avatar'  => $avatar,
			'photo'   => $avatar,
			'thumb'   => Contact::getDefaultAvatar($system, Proxy::SIZE_THUMB),
			'micro'   => Contact::getDefaultAvatar($system, Proxy::SIZE_MICRO),
			'gsid'    => GServer::getRealID((string) DI::baseUrl()),
		];
	}

	/**
	 * Correct missing or wrong data of the system contact
	 *
	 * @param array $system System contact; it is updated by reference
	 */
	private static function repairSystemContact(array &$system)
	{
		$repair = array_diff_assoc(self::getSystemContactHostFields($system), $system);
		if (empty($repair)) {
			return;
		}

		DI::logger()->notice('Repair the system contact', ['id' => $system['id'], 'old' => array_intersect_key($system, $repair), 'new' => $repair]);
		Contact::update($repair, ['id' => $system['id']]);

		if (isset($repair['uri-id'])) {
			DBA::update('account-user', ['uri-id' => $repair['uri-id']], ['uid' => 0, 'uri-id' => $system['uri-id']]);
		}

		$system = array_merge($system, $repair);
	}

	/**
	 * Create the system account
	 *
	 * @return int
	 */
	private static function createSystemAccount(): int
	{
		$system_actor_name = self::getActorName();
		if (empty($system_actor_name)) {
			DI::logger()->warning('No actor name was found.');
			return 0;
		}

		$keys = Crypto::newKeypair(4096);
		if ($keys === false) {
			DI::logger()->warning('Generation of security keys failed.');
			throw new Exception(DI::l10n()->t('SERIOUS ERROR: Generation of security keys failed.'));
		}

		$system = [
			'uid'          => 0,
			'created'      => DateTimeFormat::utcNow(),
			'self'         => true,
			'network'      => Protocol::ACTIVITYPUB,
			'name'         => 'System Account',
			'nick'         => $system_actor_name,
			'pubkey'       => $keys['pubkey'],
			'prvkey'       => $keys['prvkey'],
			'blocked'      => 0,
			'pending'      => 0,
			'contact-type' => Contact::TYPE_RELAY, // In AP this is translated to 'Application'
			'name-date'    => DateTimeFormat::utcNow(),
			'uri-date'     => DateTimeFormat::utcNow(),
			'avatar-date'  => DateTimeFormat::utcNow(),
			'closeness'    => 0,
		];

		// The fields that depend on the host name are only filled when the host name is known.
		// Otherwise they are added by "repairSystemContact" as soon as possible.
		$system = array_merge($system, self::getSystemContactHostFields($system));

		DI::logger()->info('System account to be created', ['account' => $system]);
		return Contact::insert($system);
	}

	/**
	 * Detect a usable actor name
	 *
	 * @return string actor account name
	 */
	public static function getActorName(): string
	{
		$self              = Contact::selectFirst(['nick'], ['uid' => 0, 'self' => true]);
		$systemuser        = DBA::selectFirst('user', ['nickname'], ['uid' => 0]);
		$system_actor_name = DI::config()->get('system', 'actor_name');

		if (!empty($systemuser['nickname'])) {
			if ($system_actor_name != $systemuser['nickname']) {
				DI::logger()->notice('Set the actor name to the system user name', ['name' => $systemuser['nickname'], 'systemactor' => $system_actor_name]);
				DI::config()->set('system', 'actor_name', $systemuser['nickname']);
			} else {
				DI::logger()->debug('Use system user name as system actor', ['name' => $systemuser['nickname']]);
			}
			return $systemuser['nickname'];
		}

		if (!empty($self['nick'])) {
			if ($system_actor_name != $self['nick']) {
				DI::logger()->notice('Set the actor name to the system contact name', ['name' => $self['nick'], 'systemactor' => $system_actor_name]);
				DI::config()->set('system', 'actor_name', $self['nick']);
			} else {
				DI::logger()->debug('Use system contact name as system actor', ['name' => $self['nick']]);
			}
			return $self['nick'];
		}

		if (!empty($system_actor_name)) {
			DI::logger()->notice('Use the stored system actor name', ['systemactor' => $system_actor_name]);
			return $system_actor_name;
		}

		// List of possible actor names
		$possible_accounts = ['friendica', 'actor', 'system', 'internal'];
		foreach ($possible_accounts as $name) {
			if (!DBA::exists('user', ['nickname' => $name]) && !DBA::exists('userd', ['username' => $name])) {
				DI::logger()->notice('Selected system actor', ['systemactor' => $name]);
				DI::config()->set('system', 'actor_name', $name);
				return $name;
			}
		}

		DI::logger()->warning('No system actor found');
		return '';
	}

	/**
	 * Returns true if a user record exists with the provided id
	 *
	 * @param  int $uid
	 *
	 * @return boolean
	 * @throws Exception
	 */
	public static function exists(int $uid): bool
	{
		return DBA::exists('user', ['uid' => $uid]);
	}

	/**
	 * @param  integer       $uid
	 * @param array          $fields
	 * @return array|boolean User record if it exists, false otherwise
	 * @throws Exception
	 */
	public static function getById(int $uid, array $fields = [])
	{
		return !empty($uid) ? DBA::selectFirst('user', $fields, ['uid' => $uid]) : [];
	}

	/**
	 * Returns a user record based on it's GUID
	 *
	 * @param string $guid   The guid of the user
	 * @param array  $fields The fields to retrieve
	 * @param bool   $active True, if only active records are searched
	 *
	 * @return array|boolean User record if it exists, false otherwise
	 * @throws Exception
	 */
	public static function getByGuid(string $guid, array $fields = [], bool $active = true)
	{
		if ($active) {
			$cond = ['guid' => $guid, 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false];
		} else {
			$cond = ['guid' => $guid];
		}

		return DBA::selectFirst('user', $fields, $cond);
	}

	/**
	 * @param  string        $nickname
	 * @param array          $fields
	 * @return array|boolean User record if it exists, false otherwise
	 * @throws Exception
	 */
	public static function getByNickname(string $nickname, array $fields = [])
	{
		return DBA::selectFirst('user', $fields, ['nickname' => $nickname]);
	}

	/**
	 * Set static settings for community user accounts
	 *
	 * @param integer $uid
	 * @return void
	 */
	public static function setCommunityUserSettings(int $uid)
	{
		$user = self::getById($uid, ['account-type', 'page-flags']);
		if ($user['account-type'] != self::ACCOUNT_TYPE_COMMUNITY) {
			return;
		}

		DI::pConfig()->set($uid, 'system', 'unlisted', true);

		$fields = [
			'allow_cid' => '',
			'allow_gid' => $user['page-flags'] == self::PAGE_FLAGS_PRVGROUP ? '<' . Circle::FOLLOWERS . '>' : '',
			'deny_cid'  => '',
			'deny_gid'  => '',
			'blockwall' => true,
			'blocktags' => true,
		];

		self::update($fields, $uid);

		Profile::update(['hide-friends' => true], $uid);
	}

	/**
	 * Returns the user id of a given profile URL
	 *
	 * @param string $url
	 *
	 * @return integer user id
	 * @throws Exception
	 */
	public static function getIdForURL(string $url): int
	{
		// Avoid database queries when the local node hostname isn't even part of the url.
		if (!Contact::isLocal($url)) {
			return 0;
		}

		$self = Contact::selectFirst(['uid'], ['self' => true, 'nurl' => Strings::normaliseLink($url)]);
		if (!empty($self['uid'])) {
			return $self['uid'];
		}

		$self = Contact::selectFirst(['uid'], ['self' => true, 'addr' => $url]);
		if (!empty($self['uid'])) {
			return $self['uid'];
		}

		$self = Contact::selectFirst(['uid'], ['self' => true, 'alias' => [$url, Strings::normaliseLink($url)]]);
		if (!empty($self['uid'])) {
			return $self['uid'];
		}

		return 0;
	}

	/**
	 * Returns the user id of a given contact id
	 *
	 * @param int $cid
	 *
	 * @return integer user id
	 * @throws Exception
	 */
	public static function getIdForContactId(int $cid): int
	{
		$account = Contact::selectAccountUserById($cid, ['pid', 'self', 'uid']);
		if (empty($account['pid'])) {
			return 0;
		}

		if ($account['self']) {
			return $account['uid'];
		}

		$self = Contact::selectFirstAccountUser(['uid'], ['pid' => $cid, 'self' => true]);
		return $self['uid'] ?? 0;
	}

	/**
	 * Get a user based on its email
	 *
	 * @param string $email
	 * @param array  $fields
	 * @return array|boolean User record if it exists, false otherwise
	 * @throws Exception
	 */
	public static function getByEmail(string $email, array $fields = [])
	{
		return DBA::selectFirst('user', $fields, ['email' => $email]);
	}

	/**
	 * Fetch the user array of the administrator. The first one if there are several.
	 *
	 * @param array $fields
	 * @return array user
	 * @throws Exception
	 */
	public static function getFirstAdmin(array $fields = []): array
	{
		if (!empty(DI::config()->get('config', 'admin_nickname'))) {
			return self::getByNickname(DI::config()->get('config', 'admin_nickname'), $fields);
		}

		return self::getAdminList()[0] ?? [];
	}

	/**
	 * Get owner data by user id
	 *
	 * @param int     $uid
	 * @param boolean $repairMissing Repair the owner data if it's missing
	 * @return boolean|array
	 * @throws Exception
	 */
	public static function getOwnerDataById(int $uid, bool $repairMissing = true)
	{
		if ($uid == 0) {
			return self::getSystemAccount();
		}

		if (!empty(self::$owner[$uid])) {
			return self::$owner[$uid];
		}

		$owner = DBA::selectFirst('owner-view', [], ['uid' => $uid]);
		if (!DBA::isResult($owner)) {
			if (!self::exists($uid) || !$repairMissing) {
				return false;
			}
			if (!DBA::exists('profile', ['uid' => $uid])) {
				DBA::insert('profile', ['uid' => $uid]);
			}
			if (!DBA::exists('contact', ['uid' => $uid, 'self' => true])) {
				Contact::createSelfFromUserId($uid);
			}
			$owner = self::getOwnerDataById($uid, false);
		}

		if (empty($owner['nickname'])) {
			return false;
		}

		if (!$repairMissing || $owner['account_expired']) {
			return $owner;
		}

		// Check if the returned data is valid, otherwise fix it. See issue #6122

		// Check for correct url and normalised nurl
		$url    = DI::baseUrl() . '/profile/' . $owner['nickname'];
		$repair = empty($owner['baseurl']) || empty($owner['network']) || ($owner['url'] != $url) || ($owner['nurl'] != Strings::normaliseLink($owner['url']));

		if (!$repair) {
			// Check if "addr" is present and correct
			$addr   = $owner['nickname'] . '@' . substr(DI::baseUrl(), strpos(DI::baseUrl(), '://') + 3);
			$repair = ($addr != $owner['addr']) || empty($owner['prvkey']) || empty($owner['pubkey']);
		}

		if (!$repair) {
			// Check if the avatar field is filled and the photo directs to the correct path
			$avatar = Photo::selectFirst(['resource-id'], ['uid' => $uid, 'profile' => true]);
			if (DBA::isResult($avatar)) {
				$repair = empty($owner['avatar']) || !strpos((string) $owner['photo'], (string) $avatar['resource-id']);
			}
		}

		if ($repair) {
			Contact::updateSelfFromUserID($uid);
			// Return the corrected data and avoid a loop
			$owner = self::getOwnerDataById($uid, false);
		}

		self::$owner[$uid] = $owner;
		return $owner;
	}

	/**
	 * Get owner data by nickname
	 *
	 * @return boolean|array
	 * @throws Exception
	 */
	public static function getOwnerDataByNick(string $nick)
	{
		$user = DBA::selectFirst('user', ['uid'], ['nickname' => $nick]);

		if (!DBA::isResult($user)) {
			return false;
		}

		return self::getOwnerDataById($user['uid']);
	}

	/**
	 * Returns the default circle for a given user
	 *
	 * @param int $uid User id
	 *
	 * @return int circle id
	 * @throws Exception
	 */
	public static function getDefaultCircle(int $uid): int
	{
		$user = DBA::selectFirst('user', ['def_gid'], ['uid' => $uid]);
		if (DBA::isResult($user)) {
			$default_circle = $user['def_gid'];
		} else {
			$default_circle = 0;
		}

		return $default_circle;
	}

	/**
	 * Returns the default circle for groups for a given user
	 *
	 * @param int $uid User id
	 *
	 * @return int circle id
	 * @throws Exception
	 */
	public static function getDefaultGroupCircle(int $uid): int
	{
		$default_circle = DI::pConfig()->get($uid, 'system', 'default-group-gid');
		if (empty($default_circle)) {
			$default_circle = self::getDefaultCircle($uid);
		}

		return $default_circle;
	}

	/**
	 * Fetch the language code from the given user. If the code is invalid, return the system language
	 *
	 * @param integer $uid User-Id
	 * @return string
	 */
	public static function getLanguageCode(int $uid): string
	{
		$owner = self::getOwnerDataById($uid);
		if (!empty($owner['language'])) {
			$language = DI::l10n()->toISO6391($owner['language']);
			if (in_array($language, array_keys(DI::l10n()->getLanguageCodes()))) {
				return $language;
			}
		}
		return DI::l10n()->toISO6391(DI::config()->get('system', 'language'));
	}

	/**
	 * Fetch the wanted languages for a given user
	 *
	 * @param integer $uid
	 * @return array
	 */
	public static function getWantedLanguages(int $uid): array
	{
		return DI::pConfig()->get($uid, 'channel', 'languages', [self::getLanguageCode($uid)]) ?? [];
	}

	/**
	 * Get a list of all languages that are used by the users
	 *
	 * @return array
	 */
	public static function getLanguages(): array
	{
		$cachekey  = 'user:getLanguages';
		$languages = DI::cache()->get($cachekey);
		if (!is_null($languages)) {
			return $languages;
		}

		$supported = array_keys(DI::l10n()->getLanguageCodes());
		$languages = [];
		$uids      = [];

		$condition = ["`verified` AND NOT `blocked` AND NOT `account_removed` AND NOT `account_expired` AND `uid` > ?", 0];

		$abandon_days = intval(DI::config()->get('system', 'account_abandon_days'));
		if (!empty($abandon_days)) {
			$condition = DBA::mergeConditions($condition, ["`last-activity` > ?", DateTimeFormat::utc('now - ' . $abandon_days . ' days')]);
		}

		$users = DBA::select('user', ['uid', 'language'], $condition);
		while ($user = DBA::fetch($users)) {
			$uids[] = $user['uid'];
			$code   = DI::l10n()->toISO6391($user['language']);
			if (!in_array($code, $supported)) {
				continue;
			}
			$languages[$code] = $code;
		}
		DBA::close($users);

		$channels = DBA::select('pconfig', ['uid', 'v'], ["`cat` = ? AND `k` = ? AND `v` != ?", 'channel', 'languages', '']);
		while ($channel = DBA::fetch($channels)) {
			if (!in_array($channel['uid'], $uids)) {
				continue;
			}
			$values = unserialize($channel['v'], ['allowed_classes' => false]);
			if (!empty($values) && is_array($values)) {
				foreach ($values as $language) {
					$language             = DI::l10n()->toISO6391($language);
					$languages[$language] = $language;
				}
			}
		}
		DBA::close($channels);

		foreach (DI::userDefinedChannel()->select(["NOT `languages` IS NULL"]) as $channel) {
			foreach ($channel->languages as $language) {
				$languages[$language] = $language;
			}
		}

		if (!DI::config()->get('system', 'relay_deny_undetected_language')) {
			$languages[L10n::UNDETERMINED_LANGUAGE] = L10n::UNDETERMINED_LANGUAGE;
		}

		ksort($languages);
		$languages = array_keys($languages);
		DI::cache()->set($cachekey, $languages);

		return $languages;
	}

	/**
	 * Authenticate a user with a clear text password
	 *
	 * Returns the user id associated with a successful password authentication
	 *
	 * @param mixed  $user_info
	 * @param string $password
	 * @param bool   $third_party
	 * @param bool   $with_blocked
	 * @return int User Id if authentication is successful
	 * @throws HTTPException\ForbiddenException
	 * @throws HTTPException\NotFoundException
	 */
	public static function getIdFromPasswordAuthentication($user_info, string $password, bool $third_party = false, bool $with_blocked = false): int
	{
		// Addons registered with the "authenticate" hook may create the user on the
		// fly. `getAuthenticationInfo` will fail if the user doesn't exist yet. If
		// the user doesn't exist, we should give the addons a chance to create the
		// user in our database, if applicable, before re-throwing the exception if
		// they fail.
		try {
			$user = self::getAuthenticationInfo($user_info, $with_blocked);
		} catch (Exception $e) {
			$username = (is_string($user_info) ? $user_info : $user_info['nickname'] ?? '');

			// Addons can create users, and since this 'catch' branch should only
			// execute if getAuthenticationInfo can't find an existing user, that's
			// exactly what will happen here. Creating a numeric username would create
			// ambiguity with user IDs, possibly opening up an attack vector.
			// So let's be very careful about that.
			if (empty($username) || is_numeric($username)) {
				throw $e;
			}

			return self::getIdFromAuthenticateHooks($username, $password);
		}

		if ($third_party && DI::pConfig()->get($user['uid'], '2fa', 'verified')) {
			// Third-party apps can't verify two-factor authentication, we use app-specific passwords instead
			if (AppSpecificPassword::authenticateUser($user['uid'], $password)) {
				return $user['uid'];
			}
		} elseif (!str_contains((string) $user['password'], '$')) {
			//Legacy hash that has not been replaced by a new hash yet
			if (self::hashPasswordLegacy($password) === $user['password']) {
				self::updatePasswordHashed($user['uid'], self::hashPassword($password));

				return $user['uid'];
			}
		} elseif (!empty($user['legacy_password'])) {
			//Legacy hash that has been double-hashed and not replaced by a new hash yet
			//Warning: `legacy_password` is not necessary in sync with the content of `password`
			if (password_verify(self::hashPasswordLegacy($password), (string) $user['password'])) {
				self::updatePasswordHashed($user['uid'], self::hashPassword($password));

				return $user['uid'];
			}
		} elseif (password_verify($password, (string) $user['password'])) {
			//New password hash
			if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
				self::updatePasswordHashed($user['uid'], self::hashPassword($password));
			}

			return $user['uid'];
		} else {
			return self::getIdFromAuthenticateHooks($user['nickname'], $password); // throws
		}

		throw new HTTPException\ForbiddenException(DI::l10n()->t('Login failed'));
	}

	/**
	 * Try to obtain a user ID via "authenticate" hook addons
	 *
	 * Returns the user id associated with a successful password authentication
	 *
	 * @param string $username
	 * @param string $password
	 * @return int User Id if authentication is successful
	 * @throws HTTPException\ForbiddenException
	 */
	public static function getIdFromAuthenticateHooks(string $username, string $password): int
	{
		$addon_auth = [
			'username'      => $username,
			'password'      => $password,
			'authenticated' => 0,
			'user_record'   => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		/**
		 * An addon indicates successful login by setting 'authenticated' to non-zero value and returning a user record
		 * Addons should never set 'authenticated' except to indicate success - as hooks may be chained
		 * and later addons should not interfere with an earlier one that succeeded.
		 */
		$addon_auth = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::ACCOUNT_AUTHENTICATE, $addon_auth),
		)->getArray();

		if ($addon_auth['authenticated'] && $addon_auth['user_record']) {
			return $addon_auth['user_record']['uid'];
		}

		throw new HTTPException\ForbiddenException(DI::l10n()->t('Login failed'));
	}

	/**
	 * Returns authentication info from various parameters types
	 *
	 * User info can be any of the following:
	 * - User DB object
	 * - User Id
	 * - User email, name or nickname
	 * - User array with at least the uid and the hashed password
	 *
	 * @param mixed $user_info
	 * @param bool  $with_blocked
	 * @return array|null Null if not found/determined
	 * @throws HTTPException\NotFoundException
	 */
	public static function getAuthenticationInfo($user_info, bool $with_blocked = false)
	{
		$user = null;

		if (is_object($user_info) || is_array($user_info)) {
			if (is_object($user_info)) {
				$user = (array) $user_info;
			} else {
				$user = $user_info;
			}

			if (
				!isset($user['uid'])
				|| !isset($user['password'])
				|| !isset($user['legacy_password'])
			) {
				throw new Exception(DI::l10n()->t('Not enough information to authenticate'));
			}
		} elseif (is_int($user_info) || is_string($user_info)) {
			$fields = ['uid', 'nickname', 'password', 'legacy_password'];
			if (is_int($user_info)) {
				$condition = [
					'uid'             => $user_info,
					'account_expired' => false,
					'account_removed' => false,
					'verified'        => true,
				];
				if (!$with_blocked) {
					$condition = DBA::mergeConditions($condition, ['blocked' => false]);
				}
				$user = DBA::selectFirst('user', $fields, $condition);
			} else {
				$condition = [
					"(`email` = ? OR `username` = ? OR `nickname` = ?)
					AND `verified` AND NOT `account_removed` AND NOT `account_expired`",
					$user_info, $user_info, $user_info,
				];
				if (!$with_blocked) {
					$condition = DBA::mergeConditions($condition, ['blocked' => false]);
				}
				$user = DBA::selectFirst('user', $fields, $condition);
			}

			if (!DBA::isResult($user)) {
				throw new HTTPException\NotFoundException(DI::l10n()->t('User not found'));
			}
		}

		return $user;
	}

	/**
	 * Update the day of the last activity of the given user
	 *
	 * @param array $user
	 * @param bool  $refresh_login
	 * @return void
	 */
	public static function updateLastActivity(array $user, bool $refresh_login)
	{
		$current_day = DateTimeFormat::utcNow('Y-m-d');
		if (($user['last-activity'] == $current_day) && (!$refresh_login || DateTimeFormat::utc($user['login_date'], 'z-H') == DateTimeFormat::utcNow('z-H'))) {
			return;
		}

		$fields = ['last-activity' => $current_day];
		if ($refresh_login) {
			$fields['login_date'] = DateTimeFormat::utcNow();
		}

		DI::logger()->debug('Set last activity for user', ['uid' => $user['uid'], 'fields' => $fields]);
		self::update($fields, $user['uid']);
		// Set the last activity for all identities of the user
		DBA::update('user', $fields, ['parent-uid' => $user['uid'], 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false]);

		if (!empty($user['parent-uid'])) {
			self::update($fields, $user['parent-uid']);
			DBA::update('user', $fields, ['parent-uid' => $user['parent-uid'], 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false]);
		}
	}

	/**
	 * Generates a human-readable random password
	 *
	 * @return string
	 * @throws Exception
	 */
	public static function generateNewPassword(): string
	{
		return ucfirst(Strings::getRandomName(8)) . random_int(1000, 9999);
	}

	/**
	 * Checks if the provided plaintext password has been exposed or not
	 *
	 * @param string $password
	 * @return bool
	 * @throws Exception
	 */
	public static function isPasswordExposed(string $password): bool
	{
		return DI::passwordExposedChecker()->isExposed($password);
	}

	/**
	 * Legacy hashing function, kept for password migration purposes
	 *
	 * @param string $password
	 * @return string
	 */
	private static function hashPasswordLegacy(string $password): string
	{
		return hash('whirlpool', $password);
	}

	/**
	 * Global user password hashing function
	 *
	 * @param string $password
	 * @return string
	 * @throws Exception
	 */
	public static function hashPassword(string $password): string
	{
		if (!trim($password)) {
			throw new Exception(DI::l10n()->t('Password can\'t be empty'));
		}

		return password_hash($password, PASSWORD_DEFAULT);
	}

	/**
	 * Allowed characters are a-z, A-Z, 0-9 and special characters except white spaces and accentuated letters.
	 *
	 * Password length is limited to 72 characters if the current default password hashing algorithm is Blowfish.
	 * From the manual: "Using the PASSWORD_BCRYPT as the algorithm, will result in the password parameter being
	 * truncated to a maximum length of 72 bytes."
	 *
	 * @see https://www.php.net/manual/en/function.password-hash.php#refsect1-function.password-hash-parameters
	 *
	 * @param string|null $delimiter Whether the regular expression is meant to be wrapper in delimiter characters
	 * @return string
	 */
	public static function getPasswordRegExp(?string $delimiter = null): string
	{
		$allowed_characters = ':!"#$%&\'()*+,-./;<=>?@[\]^_`{|}~';

		if ($delimiter) {
			$allowed_characters = preg_quote($allowed_characters, $delimiter);
		}

		/** @phpstan-ignore identical.alwaysTrue(value of PASSWORD_DEFAULT will be change in a future PHP version) */
		return '^[a-zA-Z0-9' . $allowed_characters . ']' . (PASSWORD_DEFAULT === PASSWORD_BCRYPT ? '{1,72}' : '+') . '$';
	}

	/**
	 * Updates a user row with a new plaintext password
	 *
	 * @param int    $uid
	 * @param string $password
	 * @return bool
	 * @throws Exception
	 */
	public static function updatePassword(int $uid, string $password): bool
	{
		$password = trim($password);

		if (empty($password)) {
			throw new Exception(DI::l10n()->t('Empty passwords are not allowed.'));
		}

		if (!DI::config()->get('system', 'disable_password_exposed', false) && self::isPasswordExposed($password)) {
			throw new Exception(DI::l10n()->t('The new password has been exposed in a public data dump, please choose another.'));
		}

		/** @phpstan-ignore identical.alwaysTrue(value of PASSWORD_DEFAULT will be change in a future PHP version) */
		if (PASSWORD_DEFAULT === PASSWORD_BCRYPT && strlen($password) > 72) {
			throw new Exception(DI::l10n()->t('The password length is limited to 72 characters.'));
		}

		if (!preg_match('/' . self::getPasswordRegExp('/') . '/', $password)) {
			throw new Exception(DI::l10n()->t("The password can't contain white spaces nor accentuated letters"));
		}

		if (!self::updatePasswordHashed($uid, self::hashPassword($password))) {
			return false;
		}

		// Sessions with another generation are logged out, only the current session stays valid
		$generation = Strings::getRandomHex(16);
		DI::pConfig()->set($uid, 'system', self::PASSWORD_GENERATION, $generation);
		if (DI::userSession()->getLocalUserId() === $uid) {
			DI::userSession()->set(self::PASSWORD_GENERATION, $generation);
		}

		return true;
	}

	/**
	 * Returns the account a password reset can be requested for
	 *
	 * @param string $login Email address or nickname
	 * @return array{uid: int, username: string, nickname: string, email: string, language: string}|null
	 */
	public static function getForPasswordReset(string $login): ?array
	{
		$condition = ['(`email` = ? OR `nickname` = ?) AND `verified` AND NOT `blocked` AND NOT `account_removed` AND NOT `account_expired`', $login, $login];
		$user      = DBA::selectFirst('user', ['uid', 'username', 'nickname', 'email', 'language'], $condition);

		return DBA::isResult($user) ? $user : null;
	}

	/**
	 * Returns the account a password reset token belongs to
	 *
	 * @return array{uid: int, username: string, nickname: string, email: string, pwdreset_time: string, language: string}|null
	 */
	public static function getByPasswordResetToken(string $tokenHash): ?array
	{
		$user = DBA::selectFirst('user', ['uid', 'username', 'nickname', 'email', 'pwdreset_time', 'language'], ['pwdreset' => $tokenHash]);

		return DBA::isResult($user) ? $user : null;
	}

	/**
	 * Removes the password reset token of an account
	 */
	public static function clearPasswordResetToken(int $uid): bool
	{
		return DBA::update('user', ['pwdreset' => null, 'pwdreset_time' => null], ['uid' => $uid]);
	}

	/**
	 * Stores the hash of a new password reset token
	 */
	public static function setPasswordResetToken(int $uid, string $tokenHash): bool
	{
		return DBA::update('user', ['pwdreset' => $tokenHash, 'pwdreset_time' => DateTimeFormat::utcNow()], ['uid' => $uid]);
	}

	/**
	 * Updates a user row with a new hashed password.
	 * Empties the password reset token field just in case.
	 *
	 * @param int    $uid
	 * @param string $password_hashed
	 * @return bool
	 * @throws Exception
	 */
	private static function updatePasswordHashed(int $uid, string $password_hashed): bool
	{
		$fields = [
			'password'        => $password_hashed,
			'pwdreset'        => null,
			'pwdreset_time'   => null,
			'legacy_password' => false,
		];
		return DBA::update('user', $fields, ['uid' => $uid]);
	}

	/**
	 * Returns if the given uid is valid and in the admin list
	 *
	 * @param int $uid
	 *
	 * @return bool
	 * @throws Exception
	 */
	public static function isSiteAdmin(int $uid): bool
	{
		return DBA::exists('user', [
			'uid'   => $uid,
			'email' => self::getAdminEmailList(),
		]);
	}

	/**
	 * Returns if the given uid is valid and a moderator
	 *
	 * @param int $uid
	 *
	 * @return bool
	 * @throws Exception
	 */
	public static function isModerator(int $uid): bool
	{
		if (self::isSiteAdmin($uid)) {
			return true;
		}

		return in_array($uid, self::getModeratorUids(), true);
	}

	/**
	 * Checks if a nickname is in the list of the forbidden nicknames
	 *
	 * Check if a nickname is forbidden from registration on the node by the
	 * admin. Forbidden nicknames (e.g. role names) can be configured in the
	 * admin panel.
	 *
	 * @param string $nickname The nickname that should be checked
	 * @return boolean True is the nickname is blocked on the node
	 */
	public static function isNicknameBlocked(string $nickname): bool
	{
		$forbidden_nicknames = DI::config()->get('system', 'forbidden_nicknames', '');
		if (!empty($forbidden_nicknames)) {
			$forbidden = explode(',', $forbidden_nicknames);
			$forbidden = array_map(trim(...), $forbidden);
		} else {
			$forbidden = [];
		}

		// Add the name of the internal actor to the "forbidden" list
		$actor_name = self::getActorName();
		if (!empty($actor_name)) {
			$forbidden[] = $actor_name;
		}

		if (empty($forbidden)) {
			return false;
		}

		// check if the nickname is in the list of blocked nicknames
		if (in_array(strtolower($nickname), $forbidden)) {
			return true;
		}

		// else return false
		return false;
	}

	/**
	 * Get avatar link for given user
	 *
	 * @param array  $user
	 * @param string $size One of the Proxy::SIZE_* constants
	 * @return string avatar link
	 * @throws Exception
	 */
	public static function getAvatarUrl(array $user, string $size = ''): string
	{
		if (empty($user['nickname'])) {
			DI::logger()->warning('Missing user nickname key');
		}

		$url = DI::baseUrl() . '/photo/';

		switch ($size) {
			case Proxy::SIZE_MICRO:
				$url .= 'micro/';
				$scale = 6;
				break;
			case Proxy::SIZE_THUMB:
				$url .= 'avatar/';
				$scale = 5;
				break;
			default:
				$url .= 'profile/';
				$scale = 4;
				break;
		}

		$updated  = '';
		$mimetype = '';

		$photo = Photo::selectFirst(['type', 'created', 'edited', 'updated'], ["scale" => $scale, 'uid' => $user['uid'], 'profile' => true]);
		if (!empty($photo)) {
			$updated  = max($photo['created'], $photo['edited'], $photo['updated']);
			$mimetype = $photo['type'];
		}

		return $url . $user['nickname'] . Images::getExtensionByMimeType($mimetype) . ($updated ? '?ts=' . strtotime((string) $updated) : '');
	}

	/**
	 * Get banner link for given user
	 *
	 * @param array  $user
	 * @return string banner link
	 * @throws Exception
	 */
	public static function getBannerUrl(array $user): string
	{
		if (empty($user['nickname'])) {
			DI::logger()->warning('Missing user nickname key');
		}

		$url = DI::baseUrl() . '/photo/banner/';

		$updated  = '';
		$mimetype = '';

		$photo = Photo::selectFirst(['type', 'created', 'edited', 'updated'], ["scale" => 3, 'uid' => $user['uid'], 'photo-type' => Photo::USER_BANNER]);
		if (!empty($photo)) {
			$updated  = max($photo['created'], $photo['edited'], $photo['updated']);
			$mimetype = $photo['type'];
		} else {
			// Only for the RC phase: Don't return an image link for the default picture
			return '';
		}

		return $url . $user['nickname'] . Images::getExtensionByMimeType($mimetype) . ($updated ? '?ts=' . strtotime((string) $updated) : '');
	}

	/**
	 * Catch-all user creation function
	 *
	 * Creates a user from the provided data array, either form fields or OpenID.
	 * Required: { username, nickname, email } or { openid_url }
	 *
	 * Performs the following:
	 * - Sends to the OpenId auth URL (if relevant)
	 * - Creates new key pairs for crypto
	 * - Create self-contact
	 * - Create profile image
	 *
	 * @param  array $data
	 * @return array
	 * @throws ErrorException
	 * @throws HTTPException\InternalServerErrorException
	 * @throws ImagickException
	 * @throws Exception
	 */
	public static function create(array $data): array
	{
		$return = ['user' => null, 'password' => ''];

		$using_invites  = DI::config()->get('system', 'invitation_only', false);
		$ignore_invites = (array_key_exists('ignore_invites', $data) && is_bool($data['ignore_invites'])) ? $data['ignore_invites'] : false;
		$invite_id      = (array_key_exists('invite_id', $data) && is_string($data['invite_id'])) ? trim($data['invite_id']) : '';

		$username   = !empty($data['username'])   ? trim((string) $data['username'])   : '';
		$nickname   = !empty($data['nickname'])   ? trim((string) $data['nickname'])   : '';
		$email      = !empty($data['email'])      ? trim((string) $data['email'])      : '';
		$openid_url = !empty($data['openid_url']) ? trim((string) $data['openid_url']) : '';
		$photo      = !empty($data['photo'])      ? trim((string) $data['photo'])      : '';
		$password   = !empty($data['password'])   ? trim((string) $data['password'])   : '';
		$password1  = !empty($data['password1'])  ? trim((string) $data['password1'])  : '';
		$confirm    = !empty($data['confirm'])    ? trim((string) $data['confirm'])    : '';
		$blocked    = !empty($data['blocked']);
		$verified   = !empty($data['verified']);
		$language   = !empty($data['language'])   ? L10n::toDirectoryName((string) $data['language']) : 'en';

		$netpublish = $publish = !empty($data['profile_publish_reg']);

		if ($password1 != $confirm) {
			throw new Exception(DI::l10n()->t('Passwords do not match. Password unchanged.'));
		} elseif ($password1 != '') {
			$password = $password1;
		}


		// Users created by the console or from the moderation page ignore invites
		if ($using_invites && !$ignore_invites) {
			if (!$invite_id) {
				throw new Exception(DI::l10n()->t('An invitation is required.'));
			}

			if (!Register::existsByHash($invite_id)) {
				throw new Exception(DI::l10n()->t('Invitation could not be verified.'));
			}
		}

		/// @todo Check if this part is really needed. We should have fetched all this data in advance
		if (empty($username) || empty($email) || empty($nickname)) {
			if ($openid_url) {
				if (!Network::isUrlValid($openid_url)) {
					throw new Exception(DI::l10n()->t('Invalid OpenID url'));
				}
				$_SESSION['register'] = 1;
				$_SESSION['openid']   = $openid_url;

				$openid = new LightOpenID(DI::baseUrl()->getHost());
				/** @phpstan-ignore-next-line $openid->identity is private, but will be set via magic setter */
				$openid->identity  = $openid_url;
				$openid->returnUrl = DI::baseUrl() . '/openid';
				$openid->required  = ['namePerson/friendly', 'contact/email', 'namePerson'];
				$openid->optional  = ['namePerson/first', 'media/image/aspect11', 'media/image/default'];
				try {
					$authurl = $openid->authUrl();
				} catch (Exception $e) {
					throw new Exception(DI::l10n()->t('We encountered a problem while logging in with the OpenID you provided. Please check the correct spelling of the ID.') . '<br />' . DI::l10n()->t('The error message was:') . $e->getMessage(), 0, $e);
				}
				System::externalRedirect($authurl);
				// NOTREACHED
			}

			throw new Exception(DI::l10n()->t('Please enter the required information.'));
		}

		if (!Network::isUrlValid($openid_url)) {
			$openid_url = '';
		}

		// collapse multiple spaces in name
		$username = preg_replace('/ +/', ' ', $username);

		$username_min_length = max(1, min(64, intval(DI::config()->get('system', 'username_min_length', 3))));
		$username_max_length = max(1, min(64, intval(DI::config()->get('system', 'username_max_length', 48))));

		if ($username_min_length > $username_max_length) {
			DI::logger()->error(DI::l10n()->t('system.username_min_length (%s) and system.username_max_length (%s) are excluding each other, swapping values.', $username_min_length, $username_max_length));
			$tmp                 = $username_min_length;
			$username_min_length = $username_max_length;
			$username_max_length = $tmp;
		}

		if (mb_strlen((string) $username) < $username_min_length) {
			throw new Exception(DI::l10n()->tt('Username should be at least %s character.', 'Username should be at least %s characters.', $username_min_length));
		}

		if (mb_strlen((string) $username) > $username_max_length) {
			throw new Exception(DI::l10n()->tt('Username should be at most %s character.', 'Username should be at most %s characters.', $username_max_length));
		}

		// So now we are just looking for a space in the display name.
		$loose_reg = DI::config()->get('system', 'no_regfullname');
		if (!$loose_reg) {
			$username = mb_convert_case((string) $username, MB_CASE_TITLE, 'UTF-8');
			if (!str_contains($username, ' ')) {
				throw new Exception(DI::l10n()->t("That doesn't appear to be your full (First Last) name."));
			}
		}

		if (!Network::isEmailDomainAllowed($email)) {
			throw new Exception(DI::l10n()->t('Your email domain is not among those allowed on this site.'));
		}

		if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !Network::isEmailDomainValid($email)) {
			throw new Exception(DI::l10n()->t('Not a valid email address.'));
		}
		if (self::isNicknameBlocked($nickname)) {
			throw new Exception(DI::l10n()->t('The nickname was blocked from registration by the nodes admin.'));
		}

		if (DI::config()->get('system', 'block_extended_register', false) && DBA::exists('user', ['email' => $email])) {
			throw new Exception(DI::l10n()->t('Cannot use that email.'));
		}

		// Disallow somebody creating an account using openid that uses the admin email address,
		// since openid bypasses email verification. We'll allow it if there is not yet an admin account.
		if (strlen($openid_url) && in_array(strtolower($email), self::getAdminEmailList())) {
			throw new Exception(DI::l10n()->t('Cannot use that email.'));
		}

		$nickname = $data['nickname'] = strtolower($nickname);

		if (!preg_match('/^[a-z0-9][a-z0-9_]*$/', $nickname)) {
			throw new Exception(DI::l10n()->t('Your nickname can only contain a-z, 0-9 and _.'));
		}

		// Check existing and deleted accounts for this nickname.
		if (
			DBA::exists('user', ['nickname' => $nickname])
			|| DBA::exists('userd', ['username' => $nickname])
		) {
			throw new Exception(DI::l10n()->t('Nickname is already registered. Please choose another.'));
		}

		$new_password         = strlen($password) ? $password : self::generateNewPassword();
		$new_password_encoded = self::hashPassword($new_password);

		$return['password'] = $new_password;

		$keys = Crypto::newKeypair(4096);
		if ($keys === false) {
			throw new Exception(DI::l10n()->t('SERIOUS ERROR: Generation of security keys failed.'));
		}

		$prvkey = $keys['prvkey'];
		$pubkey = $keys['pubkey'];

		$insert_result = DBA::insert('user', [
			'guid'             => System::createUUID(),
			'username'         => $username,
			'password'         => $new_password_encoded,
			'email'            => $email,
			'openid'           => $openid_url,
			'nickname'         => $nickname,
			'pubkey'           => $pubkey,
			'prvkey'           => $prvkey,
			'verified'         => $verified,
			'blocked'          => $blocked,
			'language'         => $language,
			'timezone'         => 'UTC',
			'register_date'    => DateTimeFormat::utcNow(),
			'default-location' => '',
		]);

		if ($insert_result) {
			$uid  = DBA::lastInsertId();
			$user = DBA::selectFirst('user', [], ['uid' => $uid]);
		} else {
			throw new Exception(DI::l10n()->t('An error occurred during registration. Please try again.'));
		}

		if (!$uid) {
			throw new Exception(DI::l10n()->t('An error occurred during registration. Please try again.'));
		}

		// if somebody clicked submit twice very quickly, they could end up with two accounts
		// due to race condition. Remove this one.
		$user_count = DBA::count('user', ['nickname' => $nickname]);
		if ($user_count > 1) {
			DBA::delete('user', ['uid' => $uid]);

			throw new Exception(DI::l10n()->t('Nickname is already registered. Please choose another.'));
		}

		$insert_result = DBA::insert('profile', [
			'uid'         => $uid,
			'name'        => $username,
			'photo'       => self::getAvatarUrl($user),
			'thumb'       => self::getAvatarUrl($user, Proxy::SIZE_THUMB),
			'publish'     => $publish,
			'net-publish' => $netpublish,
		]);
		if (!$insert_result) {
			DBA::delete('user', ['uid' => $uid]);

			throw new Exception(DI::l10n()->t('An error occurred creating your default profile. Please try again.'));
		}

		// Create the self contact
		if (!Contact::createSelfFromUserId($uid)) {
			DBA::delete('user', ['uid' => $uid]);

			throw new Exception(DI::l10n()->t('An error occurred creating your self contact. Please try again.'));
		}

		// Create a circle with no members. This allows somebody to use it
		// right away as a default circle for new contacts.
		$def_gid = Circle::create($uid, DI::l10n()->t('Friends'));
		if (!$def_gid) {
			DBA::delete('user', ['uid' => $uid]);

			throw new Exception(DI::l10n()->t('An error occurred creating your default contact circle. Please try again.'));
		}

		$fields = ['def_gid' => $def_gid];
		if (DI::config()->get('system', 'newuser_private')) {
			$fields['allow_gid'] = '<' . $def_gid . '>';
		}

		DBA::update('user', $fields, ['uid' => $uid]);

		$def_gid_groups = Circle::create($uid, DI::l10n()->t('Groups'));
		if ($def_gid_groups) {
			DI::pConfig()->set($uid, 'system', 'default-group-gid', $def_gid_groups);
		}

		// if we have no OpenID photo try to look up an avatar
		if (!strlen($photo)) {
			$photo = Network::lookupAvatarByEmail($email);
		}

		// unless there is no avatar-addon loaded
		if (strlen($photo)) {
			$photo_failure = false;

			$filename = basename($photo);
			try {
				$curlResult = DI::httpClient()->get($photo, HttpClientAccept::IMAGE, [HttpClientOptions::REQUEST => HttpClientRequest::CONTENTTYPE]);
				if ($curlResult->isSuccess()) {
					DI::logger()->debug('Got picture', ['Content-Type' => $curlResult->getHeader('Content-Type'), 'url' => $photo]);
					$img_str = $curlResult->getBodyString();
					$type    = $curlResult->getContentType();
				} else {
					$img_str = '';
					$type    = '';
				}
			} catch (\Throwable $th) {
				DI::logger()->notice('Got exception', ['code' => $th->getCode(), 'message' => $th->getMessage()]);
				$img_str = '';
				$type    = '';
			}

			$image = new Image($img_str, $type, $photo);
			if ($image->isValid()) {
				$image->scaleToSquare(300);

				$resource_id = Photo::newResource();

				// Not using Photo::PROFILE_PHOTOS here, so that it is discovered as translatable string
				$profile_album = DI::l10n()->t('Profile Photos');

				try {
					$r = Photo::store($image, $uid, 0, $resource_id, $filename, $profile_album, 4);

					if ($r === false) {
						$photo_failure = true;
					}

					$image->scaleDown(80);

					$r = Photo::store($image, $uid, 0, $resource_id, $filename, $profile_album, 5);

					if ($r === false) {
						$photo_failure = true;
					}

					$image->scaleDown(48);

					$r = Photo::store($image, $uid, 0, $resource_id, $filename, $profile_album, 6);

					if ($r === false) {
						$photo_failure = true;
					}
				} catch (StorageException $exception) {
					// The user already exists here, a missing avatar must not abort the registration
					DI::logger()->error('Avatar of the new user could not be stored', ['uid' => $uid, 'exception' => $exception]);
					$photo_failure = true;
				}

				if (!$photo_failure) {
					Photo::update(['profile' => true, 'photo-type' => Photo::USER_AVATAR], ['resource-id' => $resource_id]);
				}
			}

			Contact::updateSelfFromUserID($uid, true);
		}

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = [
			'uid' => $uid,
		];

		$eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::ACCOUNT_REGISTER, $hook_data),
		);

		self::setRegisterMethodByUserCount();

		$return['user'] = $user;

		return $return;
	}

	/**
	 * Update a user entry and distribute the changes if needed
	 *
	 * @param array   $fields
	 * @param integer $uid
	 * @return boolean
	 * @throws Exception
	 */
	public static function update(array $fields, int $uid): bool
	{
		if (!DBA::update('user', $fields, ['uid' => $uid])) {
			return false;
		}

		if (Contact::updateSelfFromUserID($uid)) {
			Profile::publishUpdate($uid);
		}

		return true;
	}

	/**
	 * Sets block state for a given user
	 *
	 * @param int  $uid   The user id
	 * @param bool $block Block state (default is true)
	 *
	 * @return bool True, if successfully blocked
	 *
	 * @throws Exception
	 */
	public static function block(int $uid, bool $block = true): bool
	{
		$self = Contact::getPublicIdByUserId($uid);
		if ($block) {
			Contact::block($self);
		} else {
			Contact::unblock($self);
		}
		return DBA::update('user', ['blocked' => $block], ['uid' => $uid]);
	}

	/**
	 * Allows a registration based on a hash
	 *
	 * @param string $hash
	 *
	 * @return bool True, if the allow was successful
	 *
	 * @throws HTTPException\InternalServerErrorException
	 * @throws Exception
	 */
	public static function allow(string $hash): bool
	{
		$register = Register::getByHash($hash);
		if (!DBA::isResult($register)) {
			return false;
		}

		$user = self::getById($register['uid']);
		if (!DBA::isResult($user)) {
			return false;
		}

		Register::deleteByHash($hash);

		DBA::update('user', ['blocked' => false, 'verified' => true], ['uid' => $register['uid']]);

		$profile = DBA::selectFirst('profile', ['net-publish'], ['uid' => $register['uid']]);

		if (DBA::isResult($profile) && $profile['net-publish'] && Search::getGlobalDirectory()) {
			$url = DI::baseUrl() . '/profile/' . $user['nickname'];
			Worker::add(Worker::PRIORITY_LOW, "Directory", $url);
		}

		$l10n = DI::l10n()->withLang($register['language']);

		return self::sendRegisterOpenEmail(
			$l10n,
			$user,
			DI::config()->get('config', 'sitename'),
			DI::baseUrl(),
			($register['password'] ?? '') ?: 'Sent in a previous email',
		);
	}

	/**
	 * Denys a pending registration
	 *
	 * @param string $hash The hash of the pending user
	 *
	 * @return bool True, if the deny was successful
	 * @throws Exception
	 */
	public static function deny(string $hash): bool
	{
		$register = Register::getByHash($hash);
		if (!DBA::isResult($register)) {
			return false;
		}

		$user = self::getById($register['uid']);
		if (!DBA::isResult($user)) {
			return false;
		}

		return self::deleteUnapproved($register['uid'])
			&& Register::deleteByHash($register['hash']);
	}

	/**
	 * Deletes a user whose registration was not approved
	 *
	 * This does not have to go through User::remove() and save the nickname permanently against re-registration, as the person was not yet allowed to have friends on this system.
	 *
	 * @throws Exception
	 */
	public static function deleteUnapproved(int $uid): bool
	{
		// Delete the avatar
		Photo::delete(['uid' => $uid]);

		return DBA::delete('user', ['uid' => $uid]);
	}

	/**
	 * Creates a new user based on a minimal set and sends an email to this user
	 *
	 * @param string $name   The user's name
	 * @param string $email  The user's email address
	 * @param string $nick   The user's nick name
	 * @param string $lang   The user's language (default is english)
	 * @param string $avatar URL to an image to use as avatar (default is to prompt user at first login)
	 * @return bool True, if the user was created successfully
	 * @throws HTTPException\InternalServerErrorException
	 * @throws ErrorException
	 * @throws ImagickException
	 */
	public static function createMinimal(string $name, string $email, string $nick, string $lang = L10n::DEFAULT, string $avatar = ''): bool
	{
		if (empty($name)
			|| empty($email)
			|| empty($nick)) {
			throw new HTTPException\InternalServerErrorException('Invalid arguments.');
		}

		$result = self::create([
			'ignore_invites' => true,
			'username'       => $name,
			'email'          => $email,
			'nickname'       => $nick,
			'verified'       => 1,
			'language'       => $lang,
			'photo'          => $avatar,
		]);

		$user     = $result['user'];
		$preamble = Strings::deindent(DI::l10n()->t('
		Dear %1$s,
			the administrator of %2$s has set up an account for you.'));
		$body = Strings::deindent(DI::l10n()->t('
		The login details are as follows:

		URL: %1$s
		Username: %2$s
		Password: %3$s

		You may change your password from your account "Settings" page after logging
		in.

		Please take a few moments to review the other account settings on that page.

		You may also wish to add some basic information to your default profile
		(on the "Profiles" page) so that other people can easily find you.

		We recommend adding a profile photo, adding some profile "keywords"
		(very useful in making new friends) - and perhaps what country you live in;
		if you do not wish to be more specific than that.

		We fully respect your right to privacy, and none of these items are necessary.
		If you are new and do not know anybody here, they may help
		you to make some new and interesting friends.

		If you ever want to delete your account, you can do so at %5$s

		Thank you and welcome to %4$s.'));

		$preamble = sprintf($preamble, $user['username'], DI::config()->get('config', 'sitename'));
		$body     = sprintf($body, DI::baseUrl(), $user['nickname'], $result['password'], DI::config()->get('config', 'sitename'), DI::baseUrl() . '/settings/removeme', );

		$email = DI::emailer()
			->newSystemMail()
			->withMessage(DI::l10n()->t('Registration details for %s', DI::config()->get('config', 'sitename')), $preamble, $body)
			->forUser($user)
			->withRecipient($user['email'])
			->build();
		return DI::emailer()->send($email);
	}

	/**
	 * Sends pending registration confirmation email
	 *
	 * @param array  $user     User record array
	 * @param string $sitename
	 * @param string $siteurl
	 * @param string $password Plaintext password
	 * @return NULL|boolean from notification() and email() inherited
	 * @throws HTTPException\InternalServerErrorException
	 */
	public static function sendRegisterPendingEmail(array $user, string $sitename, string $siteurl, string $password)
	{
		$body = Strings::deindent(DI::l10n()->t(
			'
			Dear %1$s,
			Thank you for registering at %2$s. Your account is pending for approval by the administrator.

			Your login details are as follows:

			URL: %3$s
			Username: %4$s
			Password: %5$s
		',
			$user['username'],
			$sitename,
			$siteurl,
			$user['nickname'],
			$password,
		));

		$email = DI::emailer()
			->newSystemMail()
			->withMessage(DI::l10n()->t('Registration at %s', $sitename), $body)
			->forUser($user)
			->withRecipient($user['email'])
			->build();
		return DI::emailer()->send($email);
	}

	/**
	 * Sends registration confirmation
	 *
	 * It's here as a function because the mail is sent from different parts
	 *
	 * @param L10n   $l10n     The used language
	 * @param array  $user     User record array
	 * @param string $sitename
	 * @param string $siteurl
	 * @param string $password Plaintext password
	 *
	 * @return NULL|boolean from notification() and email() inherited
	 * @throws HTTPException\InternalServerErrorException
	 */
	public static function sendRegisterOpenEmail(L10n $l10n, array $user, string $sitename, string $siteurl, string $password)
	{
		$preamble = Strings::deindent($l10n->t(
			'
				Dear %1$s,
				Thank you for registering at %2$s. Your account has been created.
			',
			$user['username'],
			$sitename,
		));
		$body = Strings::deindent($l10n->t(
			'
			The login details are as follows:

			URL: %3$s
			Username: %1$s
			Password: %5$s

			You may change your password from your account "Settings" page after logging
			in.

			Please take a few moments to review the other account settings on that page.

			You may also wish to add some basic information to your default profile
			(on the "Profiles" page) so that other people can easily find you.

			We recommend adding a profile photo, adding some profile "keywords" (very useful
			in making new friends) - and perhaps what country you live in; if you do not wish
			to be more specific than that.

			We fully respect your right to privacy, and none of these items are necessary.
			If you are new and do not know anybody here, they may help
			you to make some new and interesting friends.

			If you ever want to delete your account, you can do so at %6$s

			Thank you and welcome to %2$s.',
			$user['nickname'],
			$sitename,
			$siteurl,
			$user['username'],
			$password,
			DI::baseUrl() . '/settings/removeme',
		));

		$email = DI::emailer()
			->newSystemMail()
			->withMessage(DI::l10n()->t('Registration details for %s', $sitename), $preamble, $body)
			->forUser($user)
			->withRecipient($user['email'])
			->build();
		return DI::emailer()->send($email);
	}

	/**
	 * @param int $uid user to remove
	 * @return bool
	 * @throws HTTPException\InternalServerErrorException
	 * @throws HTTPException\NotFoundException
	 */
	public static function remove(int $uid): bool
	{
		if (empty($uid)) {
			throw new \InvalidArgumentException('uid needs to be greater than 0');
		}

		DI::logger()->notice('Removing user', ['user' => $uid]);

		$user = self::getById($uid);
		if (!$user) {
			throw new HTTPException\NotFoundException('User not found with uid: ' . $uid);
		}

		if (DBA::exists('user', ['parent-uid' => $uid])) {
			throw new \RuntimeException(DI::l10n()->t("User with delegates can't be removed, please remove delegate users first"));
		}

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = [
			'user' => $user,
		];

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::ACCOUNT_REMOVE, $hook_data),
		)->getArray();

		$user = $hook_data['user'] ?? $user;

		// save username (actually the nickname as it is guaranteed
		// unique), so it cannot be re-registered in the future.
		DBA::insert('userd', ['username' => $user['nickname']]);

		// Remove all personal settings, especially connector settings
		DBA::delete('pconfig', ['uid' => $uid]);

		// The user and related data will be deleted in Friendica\Worker\ExpireAndRemoveUsers
		DBA::update('user', ['account_removed' => true, 'account_expires_on' => DateTimeFormat::utc('now + 7 day')], ['uid' => $uid]);
		Worker::add(Worker::PRIORITY_HIGH, 'Notifier', Delivery::REMOVAL, $uid);

		// Send an update to the directory
		$self = DBA::selectFirst('contact', ['url'], ['uid' => $uid, 'self' => true]);
		Worker::add(Worker::PRIORITY_LOW, 'Directory', $self['url']);

		// Remove the user relevant data
		Worker::add(Worker::PRIORITY_NEGLIGIBLE, 'RemoveUser', $uid);

		self::setRegisterMethodByUserCount();
		return true;
	}

	/**
	 * Return all identities to a user
	 *
	 * @param int $uid The user id
	 * @return array All identities for this user
	 *
	 * Example for a return:
	 *    [
	 *        [
	 *            'uid' => 1,
	 *            'username' => 'maxmuster',
	 *            'nickname' => 'Max Mustermann'
	 *        ],
	 *        [
	 *            'uid' => 2,
	 *            'username' => 'johndoe',
	 *            'nickname' => 'John Doe'
	 *        ]
	 *    ]
	 * @throws Exception
	 */
	public static function identities(int $uid): array
	{
		if (!$uid) {
			return [];
		}

		$identities = [];

		$user = DBA::selectFirst('user', ['uid', 'nickname', 'username', 'parent-uid'], ['uid' => $uid, 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false]);
		if (!DBA::isResult($user)) {
			return $identities;
		}

		if (!$user['parent-uid']) {
			// First add our own entry
			$identities = [[
				'uid'      => $user['uid'],
				'username' => $user['username'],
				'nickname' => $user['nickname'],
			]];

			// Then add all the children
			$r = DBA::select(
				'user',
				['uid', 'username', 'nickname'],
				['parent-uid' => $user['uid'], 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false],
			);
			if (DBA::isResult($r)) {
				$identities = array_merge($identities, DBA::toArray($r));
			}
		} else {
			// First entry is our parent
			$r = DBA::select(
				'user',
				['uid', 'username', 'nickname'],
				['uid' => $user['parent-uid'], 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false],
			);
			if (DBA::isResult($r)) {
				$identities = DBA::toArray($r);
			}

			// Then add all siblings
			$r = DBA::select(
				'user',
				['uid', 'username', 'nickname'],
				['parent-uid' => $user['parent-uid'], 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false],
			);
			if (DBA::isResult($r)) {
				$identities = array_merge($identities, DBA::toArray($r));
			}
		}

		$r = DBA::p(
			"SELECT `user`.`uid`, `user`.`username`, `user`.`nickname`
			FROM `manage`
			INNER JOIN `user` ON `manage`.`mid` = `user`.`uid`
			WHERE NOT `user`.`account_removed` AND `manage`.`uid` = ?",
			$user['uid'],
		);
		if (DBA::isResult($r)) {
			$identities = array_merge($identities, DBA::toArray($r));
		}

		return $identities;
	}

	/**
	 * Check if the given user id has delegations or is delegated
	 *
	 * @param int $uid
	 * @return bool
	 */
	public static function hasIdentities(int $uid): bool
	{
		if (!$uid) {
			return false;
		}

		$user = DBA::selectFirst('user', ['parent-uid'], ['uid' => $uid, 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false]);
		if (!DBA::isResult($user)) {
			return false;
		}

		if ($user['parent-uid']) {
			return true;
		}

		if (DBA::exists('user', ['parent-uid' => $uid, 'verified' => true, 'blocked' => false, 'account_removed' => false, 'account_expired' => false])) {
			return true;
		}

		if (DBA::exists('manage', ['uid' => $uid])) {
			return true;
		}

		return false;
	}

	/**
	 * Returns statistical information about the current users of this node
	 *
	 * @return array
	 *
	 * @throws Exception
	 */
	public static function getStatistics(): array
	{
		$statistics = [
			'total_users'           => 0,
			'active_users_halfyear' => 0,
			'active_users_monthly'  => 0,
			'active_users_weekly'   => 0,
		];

		$userStmt = DBA::select(
			'owner-view',
			['uid', 'last-activity', 'last-item'],
			["`verified` AND `last-activity` > ? AND NOT `blocked`
			AND NOT `account_removed` AND NOT `account_expired`",
				DBA::NULL_DATETIME],
		);
		if (!DBA::isResult($userStmt)) {
			return $statistics;
		}

		$halfyear = time() - (180 * 24 * 60 * 60);
		$month    = time() - (30 * 24 * 60 * 60);
		$week     = time() - (7 * 24 * 60 * 60);

		while ($user = DBA::fetch($userStmt)) {
			$statistics['total_users']++;

			if ((strtotime((string) $user['last-activity']) > $halfyear) || (strtotime((string) $user['last-item']) > $halfyear)
			) {
				$statistics['active_users_halfyear']++;
			}

			if ((strtotime((string) $user['last-activity']) > $month) || (strtotime((string) $user['last-item']) > $month)
			) {
				$statistics['active_users_monthly']++;
			}

			if ((strtotime((string) $user['last-activity']) > $week) || (strtotime((string) $user['last-item']) > $week)
			) {
				$statistics['active_users_weekly']++;
			}
		}
		DBA::close($userStmt);

		return $statistics;
	}

	/**
	 * Get all users of the current node
	 *
	 * @param int    $start Start count (Default is 0)
	 * @param int    $count Count of the items per page (Default is @see Pager::ITEMS_PER_PAGE)
	 * @param string $type  The type of users, which should get (all, blocked, removed)
	 * @param string $order Order of the user list (Default is 'contact.name')
	 * @param bool   $descending Order direction (Default is ascending)
	 * @return array|bool The list of the users
	 * @throws Exception
	 */
	public static function getList(int $start = 0, int $count = Pager::ITEMS_PER_PAGE, string $type = 'all', string $order = 'name', bool $descending = false)
	{
		$param     = ['limit' => [$start, $count], 'order' => [$order => $descending]];
		$condition = [];
		switch ($type) {
			case 'active':
				$condition['account_removed'] = false;
				$condition['blocked']         = false;
				break;

			case 'blocked':
				$condition['account_removed'] = false;
				$condition['blocked']         = true;
				$condition['verified']        = true;
				break;

			case 'removed':
				$condition['account_removed'] = true;
				break;
		}

		return DBA::selectToArray('owner-view', [], $condition, $param);
	}

	/**
	 * Returns a list of lowercase admin email addresses from the comma-separated list in the config
	 *
	 * @return array
	 */
	public static function getAdminEmailList(): array
	{
		$adminEmails = strtolower(str_replace(' ', '', DI::config()->get('config', 'admin_email') ?? ''));
		if (!$adminEmails) {
			return [];
		}

		return explode(',', $adminEmails);
	}

	/**
	 * Returns the complete list of admin user accounts
	 *
	 * @param array $fields
	 * @return array
	 * @throws Exception
	 */
	public static function getAdminList(array $fields = []): array
	{
		$condition = [
			'email'           => self::getAdminEmailList(),
			'parent-uid'      => null,
			'blocked'         => false,
			'verified'        => true,
			'account_removed' => false,
			'account_expired' => false,
		];

		return DBA::selectToArray('user', $fields, $condition, ['order' => ['uid']]);
	}

	/**
	 * Returns a list of moderator user IDs from the comma-separated list in the config
	 *
	 * @return array
	 */
	public static function getModeratorUids(): array
	{
		$moderatorUsers = DI::config()->get('system', 'moderator_users');
		if (empty($moderatorUsers)) {
			return [];
		}

		$uids = [];
		foreach (explode(',', (string) $moderatorUsers) as $moderatorUid) {
			$moderatorUid = (int) trim($moderatorUid);
			if ($moderatorUid > 0) {
				$uids[$moderatorUid] = $moderatorUid;
			}
		}

		$uids = array_values($uids);
		sort($uids);

		return $uids;
	}

	/**
	 * Returns the complete list of explicitly assigned moderator user accounts
	 *
	 * @param array $fields
	 * @return array
	 * @throws Exception
	 */
	public static function getModeratorList(array $fields = []): array
	{
		$moderatorUids = array_values(array_filter(self::getModeratorUids(), fn (int $uid): bool => $uid !== 0));
		if (empty($moderatorUids)) {
			return [];
		}

		$condition = [
			'uid'             => $moderatorUids,
			'account-type'    => self::ACCOUNT_TYPE_PERSON,
			'parent-uid'      => null,
			'blocked'         => false,
			'verified'        => true,
			'account_removed' => false,
			'account_expired' => false,
		];

		return DBA::selectToArray('user', $fields, $condition, ['order' => ['uid']]);
	}

	/**
	 * Return a list of admin user accounts where each unique email address appears only once.
	 *
	 * This method is meant for admin notifications that do not need to be sent multiple times to the same email address.
	 *
	 * @param array $fields
	 * @return array
	 * @throws Exception
	 */
	public static function getAdminListForEmailing(array $fields = []): array
	{
		return array_filter(self::getAdminList($fields), function ($user) {
			static $emails = [];

			if (in_array($user['email'], $emails)) {
				return false;
			}

			$emails[] = $user['email'];

			return true;
		});
	}

	public static function setRegisterMethodByUserCount()
	{
		$max_registered_users = DI::config()->get('config', 'max_registered_users');
		if ($max_registered_users <= 0) {
			return;
		}

		$register_policy = DI::config()->get('config', 'register_policy');
		if (!in_array($register_policy, [Module\Register::OPEN, Module\Register::CLOSED])) {
			DI::logger()->debug('Unsupported register policy.', ['policy' => $register_policy]);
			return;
		}

		$users = DBA::count('user', ['blocked' => false, 'account_removed' => false, 'account_expired' => false]);
		if (($users >= $max_registered_users) && ($register_policy == Module\Register::OPEN)) {
			DI::config()->set('config', 'register_policy', Module\Register::CLOSED);
			DI::logger()->notice('Max users reached, registration is closed.', ['users' => $users, 'max' => $max_registered_users]);
		} elseif (($users < $max_registered_users) && ($register_policy == Module\Register::CLOSED)) {
			DI::config()->set('config', 'register_policy', Module\Register::OPEN);
			DI::logger()->notice('Below maximum users, registration is opened.', ['users' => $users, 'max' => $max_registered_users]);
		} else {
			DI::logger()->debug('Unchanged register policy', ['policy' => $register_policy, 'users' => $users, 'max' => $max_registered_users]);
		}
	}
}
