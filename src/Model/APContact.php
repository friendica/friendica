<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Model;

use Friendica\Content\Text\HTML;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\Protocol;
use Friendica\Core\System;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Network\HTTPException;
use Friendica\Network\Probe;
use Friendica\Protocol\ActivityNamespace;
use Friendica\Protocol\ActivityPub;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Util\Crypto;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\HTTPSignature;
use Friendica\Util\JsonLD;
use Friendica\Util\Network;
use GuzzleHttp\Psr7\Uri;

class APContact
{
	/**
	 * Fetch webfinger data
	 *
	 * @param string $addr Address
	 * @return array webfinger data
	 */
	private static function fetchWebfingerData(string $addr): array
	{
		$addr_parts = explode('@', $addr);
		if (count($addr_parts) != 2 && !Network::isValidHttpUrl($addr)) {
			return [];
		}

		if (Contact::isLocal($addr) && ($local_uid = User::getIdForURL($addr)) && ($local_owner = User::getOwnerDataById($local_uid))) {
			$data = [
				'addr'      => $local_owner['addr'],
				'baseurl'   => $local_owner['baseurl'],
				'url'       => $local_owner['url'],
				'subscribe' => $local_owner['baseurl'] . '/contact/follow?url={uri}'];

			if (!empty($local_owner['alias']) && ($local_owner['url'] != $local_owner['alias'])) {
				$data['alias'] = $local_owner['alias'];
			}

			return $data;
		}

		$webfinger = Probe::getWebfingerArray($addr, false);
		if (empty($webfinger['webfinger']['links'])) {
			return [];
		}

		$data = [
			'addr'    => '',
			'baseurl' => $webfinger['baseurl'],
			'url'     => '',
		];

		if (isset($webfinger['webfinger']['subject']) && !Network::isValidHttpUrl($webfinger['webfinger']['subject'])) {
			$addr_parts = explode('@', $webfinger['webfinger']['subject']);
			if (count($addr_parts) === 2) {
				if (str_starts_with($webfinger['webfinger']['subject'], 'acct:')) {
					$data['addr'] = str_replace('acct:', '', $webfinger['webfinger']['subject']);
				} else {
					$data['addr'] = $webfinger['webfinger']['subject'];
				}
			}
		}

		foreach ($webfinger['webfinger']['links'] as $link) {
			if (empty($link['rel'])) {
				continue;
			}

			if (!empty($link['template']) && ($link['rel'] == ActivityNamespace::OSTATUSSUB)) {
				$data['subscribe'] = $link['template'];
			} elseif (!empty($link['href']) && !empty($link['type']) && ($link['rel'] == 'self') && in_array($link['type'], ['application/activity+json', 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"'])) {
				$data['url'] = $link['href'];
			} elseif (!empty($link['href']) && !empty($link['type']) && ($link['rel'] == ActivityNamespace::WEBFINGERPROFILE) && ($link['type'] == 'text/html')) {
				$data['alias'] = $link['href'];
			}
		}

		if (!empty($data['url']) && !empty($data['alias']) && ($data['url'] == $data['alias'])) {
			unset($data['alias']);
		}

		return $data;
	}

	/**
	 * Fetch webfinger data, but only when it confirms the expected actor id
	 *
	 * @param string $addr Address to query
	 * @param string $id   Actor id that the returned data must name
	 * @return array webfinger data
	 */
	private static function fetchWebfingerDataForId(string $addr, string $id): array
	{
		$data = self::fetchWebfingerData($addr);

		// Webfinger data that names a different actor must not end up in this profile
		if (($data['url'] ?? '') !== $id) {
			return [];
		}

		return $data;
	}

	/**
	 * Cache key that marks a recent fetch attempt for the given profile url
	 *
	 * @param string $url profile url
	 * @return string
	 */
	private static function getRequestCacheKey(string $url): string
	{
		return 'apcontact:' . ItemURI::getIdByURI($url);
	}

	/**
	 * Fetches a profile from a given url
	 *
	 * @param string   $url    profile url
	 * @param ?boolean $update true = always update, false = never update, null = update when not found or outdated
	 * @return array profile array
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function getByURL(string $url, ?bool $update = null): array
	{
		if (empty($url) || Network::isUriBlocked(new Uri($url))) {
			DI::logger()->info('Domain is blocked', ['url' => $url]);
			return [];
		}

		if (!Network::isValidHttpUrl($url) && !filter_var($url, FILTER_VALIDATE_EMAIL)) {
			DI::logger()->info('Invalid URL', ['url' => $url]);
			return [];
		}

		$fetched_contact = [];

		if (empty($update)) {
			if (is_null($update)) {
				$ref_update = DateTimeFormat::utc('now - 1 month');
			} else {
				$ref_update = DBA::NULL_DATETIME;
			}

			$apcontact = DBA::selectFirst('apcontact', [], ['url' => $url]);
			if (!DBA::isResult($apcontact)) {
				$apcontact = DBA::selectFirst('apcontact', [], ['alias' => $url]);
			}

			if (!DBA::isResult($apcontact)) {
				$apcontact = DBA::selectFirst('apcontact', [], ['addr' => $url]);
			}

			if (DBA::isResult($apcontact) && ($apcontact['updated'] > $ref_update) && !empty($apcontact['pubkey']) && !empty($apcontact['uri-id'])) {
				return $apcontact;
			}

			if (!is_null($update)) {
				return DBA::isResult($apcontact) ? $apcontact : [];
			}

			if (DBA::isResult($apcontact)) {
				$fetched_contact = $apcontact;
			}
		}

		// A repeated request must not pay for WebFinger before the check below returns the stored contact.
		if (!empty($fetched_contact) && !is_null(DI::cache()->get(self::getRequestCacheKey($fetched_contact['url'])))) {
			DI::logger()->info('Multiple requests for the address', ['url' => $url, 'update' => $update]);
			return $fetched_contact;
		}

		$apcontact = self::fetchWebfingerData($url);
		if (!Network::isValidHttpUrl($url) && !isset($apcontact['url'])) {
			return $fetched_contact;
		} elseif (isset($apcontact['url'])) {
			$url = $apcontact['url'];

			// The handle and the addresses of an actor are taken from its own host
			if (Network::isValidHttpUrl($url) && (parse_url($url, PHP_URL_HOST) !== parse_url($apcontact['baseurl'], PHP_URL_HOST))) {
				$apcontact = self::fetchWebfingerData($url);
				if (($apcontact['url'] ?? '') !== $url) {
					$apcontact = [];
				}
			}
		}

		$apcontact['addr'] ??= '';

		if (!isset($apcontact['baseurl']) && empty(parse_url((string) $url, PHP_URL_PATH))) {
			$apcontact['baseurl'] = $url;
		}

		// Detect multiple fast repeating request to the same address
		// See https://github.com/friendica/friendica/issues/9303
		$cachekey = self::getRequestCacheKey($url);
		$result   = DI::cache()->get($cachekey);
		if (!is_null($result)) {
			DI::logger()->info('Multiple requests for the address', ['url' => $url, 'update' => $update, 'result' => $result]);
			if (!empty($fetched_contact)) {
				return $fetched_contact;
			}
		} else {
			DI::cache()->set($cachekey, System::callstack(20), Duration::FIVE_MINUTES);
		}

		$local_owner = [];

		if (DI::baseUrl()->isLocalUrl($url) && ($local_uid = User::getIdForURL($url))) {
			try {
				$data        = Transmitter::getProfile($local_uid);
				$local_owner = User::getOwnerDataById($local_uid);
			} catch (HTTPException\NotFoundException) {
				$data = null;
			}
		}

		if (empty($data)) {
			$local_owner = [];

			try {
				$curlResult = HTTPSignature::fetchRaw($url);
				$failed     = empty($curlResult->getBodyString())
					|| (!$curlResult->isSuccess() && ($curlResult->getReturnCode() != 410));

				if (!$failed) {
					$data   = json_decode($curlResult->getBodyString(), true);
					$failed = empty($data) || !is_array($data);
				}

				if (!$failed && ($curlResult->getReturnCode() == 410)) {
					$data   = ['@context' => ActivityPub::CONTEXT, 'id' => $url, 'type' => 'Tombstone'];
					$failed = !HTTPSignature::isAnsweredByHost($curlResult, $url);
				} elseif (!$failed && (!HTTPSignature::isValidContentType($curlResult->getContentType(), $url) || !HTTPSignature::isDeliveredByOrigin($curlResult, $data))) {
					$failed = true;
				}
			} catch (\Exception $exception) {
				DI::logger()->notice('Error fetching url', ['url' => $url, 'exception' => $exception]);
				$failed = true;
			}

			if ($failed) {
				self::markForArchival($fetched_contact ?: []);
				return $fetched_contact;
			}
		}

		$compacted = JsonLD::compact($data);
		if (empty($compacted['@id'])) {
			return $fetched_contact;
		}

		// Any server can claim any id, so a profile is only trusted when it is served by the address in its id.
		if (empty($local_owner) && ($compacted['@id'] !== $url)) {
			$id = $compacted['@id'];
			DI::logger()->info('Refetch profile because the id differs from the requested address', ['url' => $url, 'id' => $id]);

			$compacted = JsonLD::compact(HTTPSignature::fetch($id));
			if (($compacted['@id'] ?? '') !== $id) {
				DI::logger()->notice('The profile is not confirmed by the address in its id', ['url' => $url, 'id' => $id, 'refetched-id' => $compacted['@id'] ?? '']);
				return $fetched_contact;
			}

			// The webfinger data belongs to the requested address, not to the actor of the id
			$apcontact = ['addr' => ''];
		}

		return self::compactProfile($apcontact, $compacted, $url, $fetched_contact, $local_owner);
	}

	/**
	 * @param array|bool $fetched_contact
	 * @param array|bool $local_owner
	 */
	private static function compactProfile(array $apcontact, array $compacted, string $url, $fetched_contact, $local_owner): array
	{
		if ($url !== $compacted['@id']) {
			$apcontact = array_merge($apcontact, self::fetchWebfingerDataForId($compacted['@id'], $compacted['@id']));
		}

		$apcontact['url']       = $compacted['@id'];
		$apcontact['uuid']      = JsonLD::fetchElement($compacted, 'diaspora:guid', '@value');
		$apcontact['type']      = str_replace('as:', '', JsonLD::fetchElement($compacted, '@type'));
		$apcontact['following'] = JsonLD::fetchElement($compacted, 'as:following', '@id');
		$apcontact['followers'] = JsonLD::fetchElement($compacted, 'as:followers', '@id');
		$apcontact['inbox']     = (JsonLD::fetchElement($compacted, 'ldp:inbox', '@id') ?? '');
		$apcontact['outbox']    = JsonLD::fetchElement($compacted, 'as:outbox', '@id');

		$apcontact['sharedinbox'] = '';
		if (!empty($compacted['as:endpoints'])) {
			$apcontact['sharedinbox'] = (JsonLD::fetchElement($compacted['as:endpoints'], 'as:sharedInbox', '@id') ?? '');
		}

		$apcontact['featured']      = JsonLD::fetchElement($compacted, 'toot:featured', '@id');
		$apcontact['featured-tags'] = JsonLD::fetchElement($compacted, 'toot:featuredTags', '@id');

		$apcontact['nick'] = JsonLD::fetchElement($compacted, 'as:preferredUsername', '@value') ?? '';
		$apcontact['name'] = JsonLD::fetchElement($compacted, 'as:name', '@value');

		if (empty($apcontact['name'])) {
			$apcontact['name'] = $apcontact['nick'];
		}

		$apcontact['about'] = HTML::toBBCode(JsonLD::fetchElement($compacted, 'as:summary', '@value') ?? '');

		$ims = JsonLD::fetchElementArray($compacted, 'vcard:hasInstantMessage');

		if (!empty($ims)) {
			foreach ($ims as $link) {
				if (str_starts_with((string) $link, 'xmpp:')) {
					$apcontact['xmpp'] = substr((string) $link, 5);
				}
				if (str_starts_with((string) $link, 'matrix:')) {
					$apcontact['matrix'] = substr((string) $link, 7);
				}
			}
		}

		$apcontact['name'] = self::removeCustomEmojis($apcontact['name'], JsonLD::fetchElementArray($compacted, 'as:tag') ?? []);

		$apcontact['photo'] = JsonLD::fetchElement($compacted, 'as:icon', '@id');
		if (is_array($apcontact['photo']) || !empty($compacted['as:icon']['as:url']['@id'])) {
			$apcontact['photo'] = JsonLD::fetchElement($compacted['as:icon'], 'as:url', '@id');
		} elseif (empty($apcontact['photo'])) {
			$prevwidth  = 0;
			$prevheight = 0;
			$photo      = JsonLD::fetchElementArray($compacted, 'as:icon', 'as:url');
			$heights    = JsonLD::fetchElementArray($compacted, 'as:icon', 'as:height');
			$widths     = JsonLD::fetchElementArray($compacted, 'as:icon', 'as:width');
			if (is_array($photo) && is_array($heights) && is_array($widths)) {
				foreach ($photo as $key => $icon) {
					$height = $heights[$key]['@value'] ?? 0;
					$width  = $widths[$key]['@value']  ?? 0;
					if (($width >= $prevwidth) || ($height >= $prevheight)) {
						$apcontact['photo'] = $icon['@id'];
					}
					$prevwidth  = $width;
					$prevheight = $height;
				}
			}
		}

		$apcontact['header'] = JsonLD::fetchElement($compacted, 'as:image', '@id');
		if (is_array($apcontact['header']) || !empty($compacted['as:image']['as:url']['@id'])) {
			$apcontact['header'] = JsonLD::fetchElement($compacted['as:image'], 'as:url', '@id');
		}

		if (empty($apcontact['alias'])) {
			$apcontact['alias'] = JsonLD::fetchElement($compacted, 'as:url', '@id');
			if (is_array($apcontact['alias'])) {
				$apcontact['alias'] = JsonLD::fetchElement($compacted['as:url'], 'as:href', '@id');
			}
		}

		// There seem to be Mastodon versions where you can only use webfinger with the alias.
		if (isset($apcontact['alias']) && (!isset($apcontact['addr']) || !isset($apcontact['baseurl']))) {
			$apcontact = array_merge($apcontact, self::fetchWebfingerDataForId($apcontact['alias'], $compacted['@id']));
		}

		// If nothing is found yet, try to use the nick and the host of the profile URL to query the webfinger data.
		if (empty($apcontact['addr']) || empty($apcontact['baseurl'])) {
			try {
				$apcontact = array_merge($apcontact, self::fetchWebfingerDataForId($apcontact['nick'] . '@' . (new Uri($apcontact['url']))->getAuthority(), $compacted['@id']));
			} catch (\Throwable $e) {
				DI::logger()->warning('Unable to coerce APContact URL into a UriInterface object', ['url' => $apcontact['url'], 'error' => $e->getMessage()]);
			}
		}

		// The field "as:alsoKnownAs" is used by bird.gy and seems to be the only way to query the webfinger data.
		$alsoKnownAs = JsonLD::fetchElement($compacted, 'as:alsoKnownAs', '@id');
		if (isset($alsoKnownAs) && (empty($apcontact['addr']) || empty($apcontact['baseurl']))) {
			try {
				$apcontact = array_merge($apcontact, self::fetchWebfingerDataForId($alsoKnownAs . '@' . (new Uri($apcontact['url']))->getAuthority(), $compacted['@id']));
			} catch (\Throwable $e) {
				DI::logger()->warning('Unable to coerce APContact URL into a UriInterface object', ['url' => $apcontact['url'], 'error' => $e->getMessage()]);
			}
		}

		// Quit if none of the basic values are set
		if (empty($apcontact['url']) || empty($apcontact['type']) || (($apcontact['type'] != 'Tombstone') && empty($apcontact['inbox']))) {
			return $fetched_contact;
		} elseif ($apcontact['type'] == 'Tombstone') {
			// The "inbox" field must have a content
			$apcontact['inbox'] = '';
			$apcontact['addr']  = '';
		}

		// Quit if this doesn't seem to be an account at all
		if (!in_array($apcontact['type'], ActivityPub::ACCOUNT_TYPES)) {
			return $fetched_contact;
		}

		if (!isset($apcontact['addr']) && !empty($compacted['https://webfinger.net/#'])) {
			$apcontact['addr'] = JsonLD::fetchElement($compacted, 'https://webfinger.net/#');
		}

		$apcontact['pubkey'] = self::getPublicKey($compacted);

		$apcontact['manually-approve']   = (int) JsonLD::fetchElement($compacted, 'as:manuallyApprovesFollowers');
		$apcontact['posting-restricted'] = (int) JsonLD::fetchElement($compacted, 'lemmy:postingRestrictedToMods');
		$apcontact['suspended']          = (int) JsonLD::fetchElement($compacted, 'toot:suspended');

		if (!empty($compacted['as:generator'])) {
			$apcontact['baseurl']   = JsonLD::fetchElement($compacted['as:generator'], 'as:url', '@id') ?? $apcontact['baseurl'] ?? null;
			$apcontact['generator'] = JsonLD::fetchElement($compacted['as:generator'], 'as:name', '@value');
		}

		if (!empty($apcontact['following'])) {
			if (!empty($local_owner)) {
				$following = ActivityPub\Transmitter::getContacts($local_owner, [Contact::SHARING, Contact::FRIEND], 'following');
			} else {
				$following = HTTPSignature::fetch($apcontact['following']);
			}
			if (!empty($following['totalItems'])) {
				// Mastodon seriously allows for this condition?
				// Jul 14 2021 - See https://mastodon.social/@BLUW for a negative following count
				if ($following['totalItems'] < 0) {
					$following['totalItems'] = 0;
				}
				$apcontact['following_count'] = $following['totalItems'];
			}
		}

		if (!empty($apcontact['followers'])) {
			if (!empty($local_owner)) {
				$followers = ActivityPub\Transmitter::getContacts($local_owner, [Contact::FOLLOWER, Contact::FRIEND], 'followers');
			} else {
				$followers = HTTPSignature::fetch($apcontact['followers']);
			}
			if (!empty($followers['totalItems'])) {
				// Mastodon seriously allows for this condition?
				// Jul 14 2021 - See https://mastodon.online/@goes11 for a negative followers count
				if ($followers['totalItems'] < 0) {
					$followers['totalItems'] = 0;
				}
				$apcontact['followers_count'] = $followers['totalItems'];
			}
		}

		if (!empty($apcontact['outbox'])) {
			if (!empty($local_owner)) {
				$statuses_count = self::getStatusesCount($local_owner);
			} else {
				$outbox         = HTTPSignature::fetch($apcontact['outbox']);
				$statuses_count = $outbox['totalItems'] ?? 0;
			}
			if (!empty($statuses_count)) {
				// Mastodon seriously allows for this condition?
				// Jul 20 2021 - See https://chaos.social/@m11 for a negative posts count
				if ($statuses_count < 0) {
					$statuses_count = 0;
				}
				$apcontact['statuses_count'] = $statuses_count;
			}
		}

		$apcontact['indexable']    = JsonLD::fetchElement($compacted, 'toot:indexable', '@value');
		$apcontact['discoverable'] = JsonLD::fetchElement($compacted, 'toot:discoverable', '@value');
		if (is_null($apcontact['discoverable']) && in_array($apcontact['type'], ['Application', 'Service'])) {
			$apcontact['discoverable'] = false;
		}

		if (!empty($apcontact['photo'])) {
			$apcontact['photo'] = Network::addBasePath($apcontact['photo'], $apcontact['url']);

			if (!Network::isValidHttpUrl($apcontact['photo'])) {
				DI::logger()->warning('Invalid URL for photo', ['url' => $apcontact['url'], 'photo' => $apcontact['photo']]);
				$apcontact['photo'] = '';
			}
		}

		// When the photo is too large, try to shorten it by removing parts
		if (strlen($apcontact['photo'] ?? '') > 383) {
			$parts = parse_url((string) $apcontact['photo']);
			unset($parts['fragment']);
			$apcontact['photo'] = (string) Uri::fromParts((array) $parts);

			if (strlen($apcontact['photo']) > 383) {
				unset($parts['query']);
				$apcontact['photo'] = (string) Uri::fromParts((array) $parts);
			}

			if (strlen($apcontact['photo']) > 383) {
				$apcontact['photo'] = substr($apcontact['photo'], 0, 383);
			}
		}

		if (empty($apcontact['baseurl'])) {
			$apcontact['baseurl'] = null;
		}

		if (empty($apcontact['subscribe'])) {
			$apcontact['subscribe'] = null;
		}

		if (!empty($apcontact['baseurl']) && empty($fetched_contact['gsid'])) {
			$apcontact['gsid'] = GServer::getRealID($apcontact['baseurl']);
		} elseif (!empty($fetched_contact['gsid'])) {
			$apcontact['gsid'] = $fetched_contact['gsid'];
		} else {
			$apcontact['gsid'] = null;
		}

		self::unarchiveInbox($apcontact['inbox'], false, $apcontact['gsid']);

		if (!empty($apcontact['sharedinbox'])) {
			self::unarchiveInbox($apcontact['sharedinbox'], true, $apcontact['gsid']);
		}

		if ($apcontact['url'] == $apcontact['alias']) {
			$apcontact['alias'] = null;
		}

		if (empty($apcontact['uuid'])) {
			$apcontact['uri-id'] = ItemURI::getIdByURI($apcontact['url']);
		} else {
			$apcontact['uri-id'] = ItemURI::insert(['uri' => $apcontact['url'], 'guid' => $apcontact['uuid']]);
		}

		foreach (APContact\Endpoint::ENDPOINT_NAMES as $type => $name) {
			$value = JsonLD::fetchElement($compacted, $name, '@id');
			if (empty($value)) {
				continue;
			}
			APContact\Endpoint::update($apcontact['uri-id'], $type, $value);
		}

		if (!empty($compacted['as:endpoints'])) {
			foreach ($compacted['as:endpoints'] as $name => $endpoint) {
				if (empty($endpoint['@id']) || !is_string($endpoint['@id'])) {
					continue;
				}

				if (in_array($name, APContact\Endpoint::ENDPOINT_NAMES)) {
					$key = array_search($name, APContact\Endpoint::ENDPOINT_NAMES);
					APContact\Endpoint::update($apcontact['uri-id'], $key, $endpoint['@id']);
					DI::logger()->debug('Store endpoint', ['key' => $key, 'name' => $name, 'endpoint' => $endpoint['@id']]);
				} elseif (!in_array($name, ['as:sharedInbox', 'as:uploadMedia', 'as:oauthTokenEndpoint', 'as:oauthAuthorizationEndpoint', 'litepub:oauthRegistrationEndpoint'])) {
					DI::logger()->debug('Unknown endpoint', ['name' => $name, 'endpoint' => $endpoint['@id']]);
				}
			}
		}

		$apcontact['updated'] = DateTimeFormat::utcNow();

		// We delete the old entry when the URL is changed
		if ($url != $apcontact['url']) {
			// A profile fetched from a remote address must not be stored under a local URL: that row is the local
			// actor's stored contact, so writing the remote inbox and key into it would let the sender sign as the
			// local actor.
			if (DI::baseUrl()->isLocalUrl($apcontact['url'])) {
				DI::logger()->warning('Remote profile claims a local URL', ['url' => $url, 'id' => $apcontact['url']]);
				return is_array($fetched_contact) ? $fetched_contact : [];
			}

			DI::logger()->info('Delete changed profile url', ['old' => $url, 'new' => $apcontact['url']]);
			DBA::delete('apcontact', ['url' => $url]);
		}

		// Limit the length on incoming fields
		$apcontact = DI::dbaDefinition()->truncateFieldsForTable('apcontact', $apcontact);

		if (DBA::exists('apcontact', ['url' => $apcontact['url']])) {
			DBA::update('apcontact', $apcontact, ['url' => $apcontact['url']]);
		} else {
			DBA::replace('apcontact', $apcontact);
		}

		DI::logger()->info('Updated profile', ['url' => $url]);

		return DBA::selectFirst('apcontact', [], ['url' => $apcontact['url']]) ?: [];
	}

	/**
	 * Fetches the public key from a compacted actor
	 *
	 * @param array $compacted Compacted actor
	 * @return string|null RSA public key in PEM format or, for Ed25519 only actors, the Multikey in multibase form
	 */
	public static function getPublicKey(array $compacted): ?string
	{
		$pubkey = null;
		if (!empty($compacted['w3id:publicKey'])) {
			$pubkey = trim(JsonLD::fetchElement($compacted['w3id:publicKey'], 'w3id:publicKeyPem', '@value') ?? '');
			if (str_contains($pubkey, 'RSA ')) {
				$pubkey = Crypto::rsaToPem($pubkey);
			}
		}

		// When there is no RSA key, look for an Ed25519 key published as a "Multikey"
		// in "assertionMethod" and return its multibase form instead.
		if (empty($pubkey) && !empty($compacted['w3id:assertionMethod'])) {
			foreach (JsonLD::fetchElementArray($compacted, 'w3id:assertionMethod') ?? [] as $method) {
				$multibase = JsonLD::fetchElement($method, 'w3id:publicKeyMultibase', '@value');
				if (is_string($multibase) && str_starts_with($multibase, 'z6Mk')) {
					$pubkey = $multibase;
					break;
				}
			}
		}

		return $pubkey;
	}

	public static function removeCustomEmojis(string $name, array $tags): string
	{
		$original = $name;
		foreach ($tags as $tag) {
			if (empty($tag['@type']) || ($tag['@type'] != 'toot:Emoji')) {
				continue;
			}
			$name = trim(str_replace($tag['as:name'], '', $name));
		}

		return $name ?: $original;
	}

	/**
	 * Fetch the number of statuses for the given owner
	 *
	 * @param array $owner
	 *
	 * @return integer
	 */
	private static function getStatusesCount(array $owner): int
	{
		$condition = [
			'private'        => [Item::PUBLIC, Item::UNLISTED],
			'author-id'      => Contact::getIdForURL($owner['url'], 0, false),
			'gravity'        => [Item::GRAVITY_PARENT, Item::GRAVITY_COMMENT],
			'network'        => Protocol::DFRN,
			'parent-network' => Protocol::FEDERATED,
			'deleted'        => false,
			'visible'        => true,
		];

		$count = Post::countPosts($condition);

		return $count;
	}

	/**
	 * Mark the given AP Contact as "to archive"
	 *
	 * @param array $apcontact
	 * @return void
	 */
	public static function markForArchival(array $apcontact)
	{
		if (!empty($apcontact['inbox'])) {
			DI::logger()->info('Set inbox status to failure', ['inbox' => $apcontact['inbox']]);
			HTTPSignature::setInboxStatus($apcontact['inbox'], false, false, $apcontact['gsid']);
		}

		if (!empty($apcontact['sharedinbox'])) {
			// Check if there are any available inboxes
			$available = DBA::exists('apcontact', ["`sharedinbox` = ? AnD `inbox` IN (SELECT `url` FROM `inbox-status` WHERE `success` > `failure`)",
				$apcontact['sharedinbox']]);
			if (!$available) {
				// If all known personal inboxes are failing then set their shared inbox to failure as well
				DI::logger()->info('Set shared inbox status to failure', ['sharedinbox' => $apcontact['sharedinbox']]);
				HTTPSignature::setInboxStatus($apcontact['sharedinbox'], false, true, $apcontact['gsid']);
			}
		}
	}

	/**
	 * Unmark the given AP Contact as "to archive"
	 *
	 * @param array $apcontact
	 * @return void
	 */
	public static function unmarkForArchival(array $apcontact)
	{
		if (!empty($apcontact['inbox'])) {
			DI::logger()->info('Set inbox status to success', ['inbox' => $apcontact['inbox']]);
			HTTPSignature::setInboxStatus($apcontact['inbox'], true, false, $apcontact['gsid']);
		}
		if (!empty($apcontact['sharedinbox'])) {
			DI::logger()->info('Set shared inbox status to success', ['sharedinbox' => $apcontact['sharedinbox']]);
			HTTPSignature::setInboxStatus($apcontact['sharedinbox'], true, true, $apcontact['gsid']);
		}
	}

	/**
	 * Unarchive inboxes
	 *
	 * @param string  $url    inbox url
	 * @param boolean $shared Shared Inbox
	 * @param int     $gsid   Global server id
	 * @return void
	 */
	private static function unarchiveInbox(string $url, bool $shared, ?int $gsid = null)
	{
		if (empty($url)) {
			return;
		}

		HTTPSignature::setInboxStatus($url, true, $shared, $gsid);
	}

	/**
	 * Check if the apcontact is a relay account
	 *
	 * @param array $apcontact
	 *
	 * @return bool
	 */
	public static function isRelay(array $apcontact): bool
	{
		if (!in_array($apcontact['type'] ?? '', ['Application', 'Group', 'Service'])) {
			return false;
		}

		if ($apcontact['baseurl'] === 'https://tags.pub') {
			return true;
		}

		$path = parse_url((string) $apcontact['url'], PHP_URL_PATH);
		if (($apcontact['type'] == 'Group') && !empty($apcontact['followers']) && ($apcontact['nick'] == 'relay') && ($path == '/actor')) {
			return true;
		}

		if (in_array($apcontact['type'], ['Application', 'Service']) && empty($apcontact['following']) && empty($apcontact['followers']) && !$apcontact['discoverable']) {
			return true;
		}

		if (($apcontact['type'] == 'Application') && ($apcontact['nick'] == 'relay') && in_array($path, ['/actor', '/relay'])) {
			return true;
		}

		if (($apcontact['type'] == 'Application') && !empty($apcontact['gsid'])) {
			$gserver = DBA::selectFirst('gserver', ['platform'], ['id' => $apcontact['gsid']]);
			if (($gserver['platform'] ?? '') == 'peertube') {
				return true;
			}
		}

		return false;
	}
}
