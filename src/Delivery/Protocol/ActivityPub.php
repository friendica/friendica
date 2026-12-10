<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Protocol;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\System\System;
use Friendica\Base\Queue\Worker;
use Friendica\DI;
use Friendica\Domain\Contact\APContact;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\User;
use Friendica\Base\Util\HTTPSignature;
use Friendica\Base\Util\JsonLD;
use Friendica\Delivery\Worker\AddContact;
use Friendica\Delivery\Protocol\ActivityPub\Receiver;
use Friendica\Domain\Contact\UserContact;

/**
 * ActivityPub Protocol class
 *
 * The ActivityPub Protocol is a message exchange protocol defined by the W3C.
 * https://www.w3.org/TR/activitypub/
 * https://www.w3.org/TR/activitystreams-core/
 * https://www.w3.org/TR/activitystreams-vocabulary/
 *
 * https://blog.joinmastodon.org/2018/06/how-to-implement-a-basic-activitypub-server/
 * https://blog.joinmastodon.org/2018/07/how-to-make-friends-and-verify-requests/
 *
 * Digest: https://tools.ietf.org/html/rfc5843
 * https://tools.ietf.org/html/draft-cavage-http-signatures-10#ref-15
 *
 * Mastodon implementation of supported activities:
 * https://github.com/tootsuite/mastodon/blob/master/app/lib/activitypub/activity.rb#L26
 *
 * Funkwhale:
 * http://docs-funkwhale-funkwhale-549-music-federation-documentation.preview.funkwhale.audio/federation/index.html
 *
 * To-do:
 * - Polling the outboxes for missing content?
 *
 * Missing parts from DFRN:
 * - Public Group
 * - Private Group
 * - Relocation
 */
class ActivityPub
{
	public const PUBLIC_COLLECTION = 'https://www.w3.org/ns/activitystreams#Public';
	public const CONTEXT           = [
		'https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1',
		[
			'ostatus'            => 'http://ostatus.org#',
			'vcard'              => 'http://www.w3.org/2006/vcard/ns#',
			'dfrn'               => 'http://purl.org/macgirvin/dfrn/1.0/',
			'diaspora'           => 'https://diasporafoundation.org/ns/',
			'litepub'            => 'http://litepub.social/ns#',
			'toot'               => 'http://joinmastodon.org/ns#',
			'quote'              => 'https://w3id.org/fep/044f#quote',
			'quoteUri'           => 'http://fedibird.com/ns#quoteUri',
			'quoteAuthorization' => [
				'@id'   => 'https://w3id.org/fep/044f#quoteAuthorization',
				'@type' => '@id',
			],
			'QuoteAuthorization' => 'https://w3id.org/fep/044f#QuoteAuthorization',
			'QuoteRequest'       => 'https://w3id.org/fep/044f#QuoteRequest',
			'gts'                => 'https://gotosocial.org/ns#',
			'interactingObject'  => [
				'@id'   => 'gts:interactingObject',
				'@type' => '@id',
			],
			'interactionTarget' => [
				'@id'   => 'gts:interactionTarget',
				'@type' => '@id',
			],
			'interactionPolicy' => [
				'@id'   => 'gts:interactionPolicy',
				'@type' => '@id',
			],
			'canQuote' => [
				'@id'   => 'gts:canQuote',
				'@type' => '@id',
			],
			'automaticApproval' => [
				'@id'   => 'gts:automaticApproval',
				'@type' => '@id',
			],
			'manualApproval' => [
				'@id'   => 'gts:manualApproval',
				'@type' => '@id',
			],
			'featured' => [
				"@id"   => 'toot:featured',
				"@type" => '@id',
			],
			'schema'                    => 'http://schema.org#',
			'manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers',
			'sensitive'                 => 'as:sensitive', 'Hashtag' => 'as:Hashtag',
			'quoteUrl'                  => 'as:quoteUrl',
			'conversation'              => 'ostatus:conversation',
			'directMessage'             => 'litepub:directMessage',
			'EmojiReact'                => 'litepub:EmojiReact',
			'emojiReactions'            => ['@id' => 'http://fedibird.com/ns#emojiReactions', '@type' => '@id'],
			'discoverable'              => 'toot:discoverable',
			'indexable'                 => 'toot:indexable',
			'votersCount'               => 'toot:votersCount',
			'PropertyValue'             => 'schema:PropertyValue',
			'value'                     => 'schema:value',
		],
	];
	public const ACCOUNT_TYPES = ['Person', 'Organization', 'Service', 'Group', 'Application', 'Tombstone'];

	public const ARTICLE_DEFAULT     = 0;
	public const ARTICLE_USE_SUMMARY = 1;
	public const ARTICLE_EMBED_TITLE = 2;

	/** Maximum number of pages that are followed when fetching an outbox */
	public const MAX_OUTBOX_PAGES = 20;

	/**
	 * Checks if the web request is done for the AP protocol
	 *
	 * @return bool is it AP?
	 */
	public static function isRequest(): bool
	{
		header('Vary: Accept', false);
		if (stristr($_SERVER['HTTP_ACCEPT'] ?? '', 'application/activity+json') || stristr($_SERVER['HTTP_ACCEPT'] ?? '', 'application/ld+json')) {
			DI::logger()->debug('Is AP request', ['accept' => $_SERVER['HTTP_ACCEPT'], 'agent' => $_SERVER['HTTP_USER_AGENT'] ?? '']);
			return true;
		}

		if (stristr($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
			DI::logger()->debug('Is JSON request', ['accept' => $_SERVER['HTTP_ACCEPT'], 'agent' => $_SERVER['HTTP_USER_AGENT'] ?? '']);
			return true;
		}

		return false;
	}

	private static function getAccountType(array $apcontact): int
	{
		$accounttype = -1;

		$accounttype = match ($apcontact['type']) {
			'Person'       => User::ACCOUNT_TYPE_PERSON,
			'Organization' => User::ACCOUNT_TYPE_ORGANISATION,
			'Service'      => User::ACCOUNT_TYPE_NEWS,
			'Group'        => User::ACCOUNT_TYPE_COMMUNITY,
			'Application'  => User::ACCOUNT_TYPE_RELAY,
			'Tombstone'    => User::ACCOUNT_TYPE_DELETED,
			default        => $accounttype,
		};

		return $accounttype;
	}

	/**
	 * Fetches a profile from the given url into an array that is compatible to Probe::uri
	 *
	 * @param string  $url    profile url
	 * @param boolean $update Update the profile
	 * @return array
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function probeProfile(string $url, bool $update = true): array
	{
		$apcontact = APContact::getByURL($url, $update);
		if (empty($apcontact)) {
			return [];
		}

		$profile                 = ['network' => Protocol::ACTIVITYPUB];
		$profile['nick']         = $apcontact['nick'];
		$profile['name']         = $apcontact['name'];
		$profile['guid']         = $apcontact['uuid'];
		$profile['url']          = $apcontact['url'];
		$profile['addr']         = $apcontact['addr'];
		$profile['alias']        = $apcontact['alias'];
		$profile['following']    = $apcontact['following'];
		$profile['followers']    = $apcontact['followers'];
		$profile['inbox']        = $apcontact['inbox'];
		$profile['outbox']       = $apcontact['outbox'];
		$profile['sharedinbox']  = $apcontact['sharedinbox'];
		$profile['photo']        = $apcontact['photo'];
		$profile['header']       = $apcontact['header'];
		$profile['account-type'] = self::getAccountType($apcontact);
		$profile['community']    = ($profile['account-type'] == User::ACCOUNT_TYPE_COMMUNITY);
		// $profile['keywords']
		// $profile['location']
		$profile['about']            = $apcontact['about'];
		$profile['xmpp']             = $apcontact['xmpp'];
		$profile['matrix']           = $apcontact['matrix'];
		$profile['batch']            = $apcontact['sharedinbox'];
		$profile['notify']           = $apcontact['inbox'];
		$profile['poll']             = $apcontact['outbox'];
		$profile['pubkey']           = $apcontact['pubkey'];
		$profile['subscribe']        = $apcontact['subscribe'];
		$profile['manually-approve'] = $apcontact['manually-approve'];
		$profile['baseurl']          = $apcontact['baseurl'];
		$profile['gsid']             = $apcontact['gsid'];

		if (!is_null($apcontact['discoverable'])) {
			$profile['hide'] = !$apcontact['discoverable'];
		}

		if (!is_null($apcontact['indexable']) && !$apcontact['indexable']) {
			$profile['hide'] = true;
		}

		// Remove all "null" fields
		foreach ($profile as $field => $content) {
			if (is_null($content)) {
				unset($profile[$field]);
			}
		}

		return $profile;
	}

	/**
	 * Fetches activities from the outbox of a given profile and processes it
	 *
	 * The number of followed pages is always capped at self::MAX_OUTBOX_PAGES, even when $max is 0 (unlimited items).
	 *
	 * @param string  $url
	 * @param integer $uid User ID
	 * @param integer $max Maximum number of activities to fetch (0 = all)
	 * @param boolean $latest Fetch the latest activities from the last page of outboxes that are sorted ascending (like NodeBB)
	 * @return void
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	public static function fetchOutbox(string $url, int $uid, int $max = 0, bool $latest = false)
	{
		self::fetchOutboxPage($url, $uid, $max, 1, $latest);
	}

	/**
	 * Fetches a single outbox page and follows the "first" link up to a maximum number of pages
	 *
	 * The number of followed pages is always capped at self::MAX_OUTBOX_PAGES, even when $max is 0 (unlimited items).
	 *
	 * @param string  $url
	 * @param integer $uid  User ID
	 * @param integer $max  Maximum number of activities to fetch (0 = all)
	 * @param integer $page Number of the page that is fetched
	 * @param boolean $latest Fetch the latest activities from the last page of outboxes that are sorted ascending (like NodeBB)
	 * @return void
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	private static function fetchOutboxPage(string $url, int $uid, int $max, int $page, bool $latest = false): void
	{
		if ($page > self::MAX_OUTBOX_PAGES) {
			DI::logger()->info('Reached maximum number of outbox pages', ['url' => $url, 'uid' => $uid, 'pages' => self::MAX_OUTBOX_PAGES]);
			return;
		}

		$data = HTTPSignature::fetch($url, $uid);
		if (empty($data)) {
			return;
		}

		if ($latest && !empty($data['last']) && is_string($data['last'])) {
			$data = HTTPSignature::fetch($data['last'], $uid);
			if (empty($data)) {
				return;
			}
			$data['orderedItems'] = array_reverse($data['orderedItems'] ?? []);
		}

		if (!empty($data['orderedItems'])) {
			$items = $data['orderedItems'];
		} elseif (!empty($data['first']['orderedItems'])) {
			$items = $data['first']['orderedItems'];
		} elseif (!empty($data['first']) && is_string($data['first'])) {
			self::fetchOutboxPage($data['first'], $uid, $max, $page + 1);
			return;
		} else {
			$items = [];
		}

		$count = 0;
		foreach ($items as $activity) {
			$ldactivity = JsonLD::compact($activity);
			Receiver::processActivity($ldactivity, '', $uid, true);
			if ($max > 0 && ++$count >= $max) {
				DI::logger()->info('Reached maximum number of activities to fetch', ['url' => $url, 'uid' => $uid, 'max' => $max]);
				return;
			}
		}
	}

	/**
	 * Fetch items from AP endpoints
	 *
	 * @param string $url              Address of the endpoint
	 * @param integer $uid             Optional user id
	 * @param integer $start_timestamp Internally used parameter to stop fetching after some time
	 * @return array Endpoint items
	 */
	public static function fetchItems(string $url, int $uid = 0, int $start_timestamp = 0): array
	{
		$start_timestamp = $start_timestamp ?: time();

		if ((time() - $start_timestamp) > 60) {
			DI::logger()->info('Fetch time limit reached', ['url' => $url, 'uid' => $uid]);
			return [];
		}

		$data = HTTPSignature::fetch($url, $uid);
		if (empty($data)) {
			return [];
		}

		if (!empty($data['orderedItems'])) {
			$items = $data['orderedItems'];
		} elseif (!empty($data['first']['orderedItems'])) {
			$items = $data['first']['orderedItems'];
		} elseif (!empty($data['items'])) {
			$items = $data['items'];
		} elseif (!empty($data['first']['items'])) {
			$items = $data['first']['items'];
		} elseif (!empty($data['first']) && is_string($data['first']) && ($data['first'] != $url)) {
			return self::fetchItems($data['first'], $uid, $start_timestamp);
		} elseif (isset($data['first']) && isset($data['first']['next']) && ($data['first']['next'] != $url)) {
			return self::fetchItems($data['first']['next'], $uid, $start_timestamp);
		} else {
			return [];
		}

		if (!empty($data['first']['next']) && is_string($data['first']['next'])) {
			$items = array_merge($items, self::fetchItems($data['first']['next'], $uid, $start_timestamp));
		} elseif (!empty($data['next']) && is_string($data['next'])) {
			$items = array_merge($items, self::fetchItems($data['next'], $uid, $start_timestamp));
		}

		return $items;
	}

	/**
	 * Checks if the given contact url does support ActivityPub
	 *
	 * @param string  $url    profile url
	 * @param boolean $update true = always update, false = never update, null = update when not found or outdated
	 * @return boolean
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function isSupportedByContactUrl(string $url, $update = null): bool
	{
		return !empty(APContact::getByURL($url, $update));
	}

	public static function isAcceptedRequester(int $uid = 0): bool
	{
		$called_by = System::callstack(1);

		$signer = HTTPSignature::getSigner('', $_SERVER);
		if (!$signer) {
			DI::logger()->debug('No signer or invalid signature', ['uid' => $uid, 'agent' => $_SERVER['HTTP_USER_AGENT'] ?? '', 'called_by' => $called_by]);
			return false;
		}

		// Fetching the signer calls back the remote system, which can wait on this request.
		$apcontact = APContact::getByURL($signer, false);
		if (empty($apcontact)) {
			AddContact::add(Worker::PRIORITY_LOW, 0, $signer);
			DI::logger()->info('APContact not found', ['uid' => $uid, 'handle' => $signer, 'called_by' => $called_by]);
			return false;
		}

		if (empty($apcontact['gsid']) || empty($apcontact['baseurl'])) {
			DI::logger()->debug('No server found', ['uid' => $uid, 'signer' => $signer, 'called_by' => $called_by]);
			return false;
		}

		$contact = Contact::getByURL($signer, false, ['id', 'baseurl', 'gsid']);
		if (!empty($contact) && UserContact::isBlocked($contact['id'], $uid)) {
			DI::logger()->info('Requesting contact is blocked', ['uid' => $uid, 'id' => $contact['id'], 'signer' => $signer, 'baseurl' => $contact['baseurl'], 'called_by' => $called_by]);
			return false;
		}

		$limited = DI::config()->get('system', 'limited_servers');
		if (!empty($limited)) {
			$servers = explode(',', str_replace(' ', '', $limited));
			$host    = parse_url((string) $apcontact['baseurl'], PHP_URL_HOST);
			if (!empty($host) && in_array($host, $servers)) {
				return false;
			}
		}

		if (DI::userGServer()->isIgnoredByUser($uid, $apcontact['gsid'])) {
			return false;
		}

		DI::logger()->debug('Server is an accepted requester', ['uid' => $uid, 'id' => $apcontact['gsid'], 'url' => $apcontact['baseurl'], 'signer' => $signer, 'called_by' => $called_by]);

		return true;
	}
}
