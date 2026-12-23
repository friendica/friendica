<?php

/**
 * Copyright (C) 2010-2026, the Friendica project
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 */

namespace Friendica\Protocol\ATProtocol;

use Friendica\Content\Text\HTML;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\Protocol;
use Friendica\Model\Contact;
use Friendica\Model\GServer;
use Friendica\Protocol\ATProtocol;
use Friendica\Util\DateTimeFormat;
use Psr\Log\LoggerInterface;

/**
 * Class to handle AT Protocol actors
 */
class Actor
{
	// Bound each list independently, even if the server always sends a fresh cursor.
	private const MAX_CONTACT_PAGES = 1000;
	private const MAX_EMPTY_PAGES   = 10;

	/**
	 * Initialize the actor service.
	 *
	 * @param LoggerInterface $logger
	 * @param ATProtocol $atprotocol
	 * @param IManageConfigValues $config
	 */
	public function __construct(private readonly LoggerInterface $logger, private readonly ATProtocol $atprotocol, private readonly IManageConfigValues $config) {}

	/**
	 * Synchronize the contacts (followers, sharers) for the given user
	 *
	 * @param integer $uid User ID
	 * @return bool False if either list was incomplete and contacts were left unchanged
	 */
	public function syncContacts(int $uid): bool
	{
		$this->logger->info('Sync contacts for user - start', ['uid' => $uid]);
		$contacts = Contact::selectToArray(['id', 'url', 'rel'], ['uid' => $uid, 'network' => Protocol::ATPROTO, 'rel' => [Contact::FRIEND, Contact::SHARING, Contact::FOLLOWER]]);

		$following = $this->fetchContactDids($uid, 'app.bsky.graph.getFollows', 'follows');
		if ($following === null) {
			return false;
		}

		$followers = $this->fetchContactDids($uid, 'app.bsky.graph.getFollowers', 'followers');
		if ($followers === null) {
			return false;
		}

		$follows = array_fill_keys($following, Contact::SHARING);
		foreach ($followers as $did) {
			$follows[$did] = ($follows[$did] ?? 0) | Contact::FOLLOWER;
		}

		foreach ($contacts as $contact) {
			if (empty($follows[$contact['url']])) {
				Contact::update(['rel' => Contact::NOTHING], ['id' => $contact['id']]);
			}
		}

		foreach ($follows as $did => $rel) {
			$contact = $this->getContactByDID($did, $uid, $uid);
			if (($contact['rel'] != $rel) && ($contact['uid'] != 0)) {
				Contact::update(['rel' => $rel], ['id' => $contact['id']]);
			}
		}
		$this->logger->info('Sync contacts for user - done', ['uid' => $uid]);

		return true;
	}

	/**
	 * @return string[]|null All DIDs in the list, or null if a page could not be read.
	 */
	private function fetchContactDids(int $uid, string $method, string $list): ?array
	{
		$dids       = [];
		$seen       = [];
		$emptyPages = 0;
		$parameters = [
			'actor'  => $this->atprotocol->getUserDid($uid),
			'limit'  => 100,
			'cursor' => '',
		];

		while (true) {
			$data = $this->atprotocol->XRPCGet($method, $parameters, $uid);
			if (isset($data->code) || !is_array($data->$list ?? null)) {
				$this->logger->warning('Could not fetch contact list, leaving contacts unchanged', ['uid' => $uid, 'list' => $list, 'code' => $data->code ?? null]);
				return null;
			}

			foreach ($data->$list as $profile) {
				if (!is_string($profile->did ?? null) || $profile->did === '') {
					$this->logger->warning('Missing contact DID, leaving contacts unchanged', ['uid' => $uid, 'list' => $list]);
					return null;
				}
				$dids[] = $profile->did;
			}

			// An empty page can still point to more contacts.
			$cursor = $data->cursor ?? '';
			if (!is_string($cursor) || isset($seen[$cursor])) {
				$this->logger->warning('Invalid or repeated cursor, leaving contacts unchanged', ['uid' => $uid, 'list' => $list]);
				return null;
			}
			if ($cursor === '') {
				return $dids;
			}

			$seen[$cursor] = true;
			$emptyPages    = $data->$list === [] ? $emptyPages + 1 : 0;
			if ($emptyPages >= self::MAX_EMPTY_PAGES || count($seen) >= self::MAX_CONTACT_PAGES) {
				$this->logger->warning('Contact list pagination limit reached, leaving contacts unchanged', ['uid' => $uid, 'list' => $list, 'pages' => count($seen), 'empty' => $emptyPages]);
				return null;
			}

			$parameters['cursor'] = $cursor;
		}
	}

	/**
	 * Update a contact for a given DID and user id
	 *
	 * @param string  $did         DID (did:plc:... or did:web:...)
	 * @param integer $contact_uid User id of the contact to be updated
	 * @return void
	 */
	public function updateContactByDID(string $did, int $contact_uid): void
	{
		$profile = $this->atprotocol->XRPCGet('app.bsky.actor.getProfile', ['actor' => $did]);
		if (empty($profile) || empty($profile->did)) {
			return;
		}

		$nick = $profile->handle      ?? $profile->did;
		$name = $profile->displayName ?? $nick;

		$fields = [
			'alias'   => $this->getProfileLink($profile->did),
			'name'    => $name ?: $nick,
			'nick'    => $nick,
			'addr'    => $nick,
			'updated' => DateTimeFormat::utcNow(DateTimeFormat::MYSQL),
		];

		if (!empty($profile->description)) {
			$fields['about'] = HTML::toBBCode($profile->description);
		}

		if (!empty($profile->banner)) {
			$fields['header'] = $profile->banner;
		}

		$directory = $this->atprotocol->getDidDocument($profile->did);
		if (!empty($directory->service)) {
			foreach ($directory->service as $service) {
				if (($service->id == '#atproto_pds') && ($service->type == 'AtprotoPersonalDataServer') && !empty($service->serviceEndpoint)) {
					$fields['baseurl'] = $service->serviceEndpoint;
				}
			}

			if (!empty($fields['baseurl'])) {
				GServer::check($fields['baseurl'], Protocol::ATPROTO);
				$fields['gsid'] = GServer::getRealID($fields['baseurl'], true);
			}

			if (!empty($directory->verificationMethod)) {
				foreach ($directory->verificationMethod as $method) {
					if (!empty($method->publicKeyMultibase)) {
						$fields['pubkey'] = $method->publicKeyMultibase;
					}
				}
			}
		}

		Contact::update($fields, ['nurl' => $profile->did, 'network' => Protocol::ATPROTO]);

		if (!empty($profile->avatar)) {
			$contact = Contact::selectFirst(['id', 'avatar'], ['network' => Protocol::ATPROTO, 'nurl' => $did, 'uid' => 0]);
			if (!empty($contact['id']) && ($contact['avatar'] != $profile->avatar)) {
				Contact::updateAvatar($contact['id'], $profile->avatar);
			}
		}

		$this->logger->notice('Update global profile', ['did' => $profile->did, 'fields' => $fields]);

		if (!empty($profile->viewer) && ($contact_uid != 0)) {
			if (!empty($profile->viewer->following) && !empty($profile->viewer->followedBy)) {
				$user_fields = ['rel' => Contact::FRIEND];
			} elseif (!empty($profile->viewer->following) && empty($profile->viewer->followedBy)) {
				$user_fields = ['rel' => Contact::SHARING];
			} elseif (empty($profile->viewer->following) && !empty($profile->viewer->followedBy)) {
				$user_fields = ['rel' => Contact::FOLLOWER];
			} else {
				$user_fields = ['rel' => Contact::NOTHING];
			}
			Contact::update($user_fields, ['nurl' => $profile->did, 'network' => Protocol::ATPROTO, 'uid' => $contact_uid]);
			$this->logger->notice('Update user profile', ['uid' => $contact_uid, 'did' => $profile->did, 'fields' => $user_fields]);
		}
	}

	/**
	 * Fetch and possibly create a contact for a given DID
	 *
	 * @param string  $did         The contact DID
	 * @param integer $uid         "0" when either the public contact or the user contact is desired
	 * @param integer $contact_uid If not found, the contact will be created for this user id
	 * @param boolean $auto_update Default "false". If activated, the contact will be updated every 24 hours
	 * @return array Contact array
	 */
	public function getContactByDID(string $did, int $uid, int $contact_uid, bool $auto_update = false): array
	{
		$contact = Contact::selectFirst([], ['network' => Protocol::ATPROTO, 'nurl' => $did, 'uid' => [$contact_uid, $uid]], ['order' => ['uid' => true]]);

		if (!empty($contact) && (!$auto_update || ($contact['updated'] > DateTimeFormat::utc('now -24 hours')))) {
			return $contact;
		}

		if (empty($contact)) {
			$fields = [
				'uid'      => $contact_uid,
				'network'  => Protocol::ATPROTO,
				'priority' => 1,
				'writable' => true,
				'blocked'  => false,
				'readonly' => false,
				'pending'  => false,
				'url'      => $did,
				'nurl'     => $did,
				'alias'    => $this->getProfileLink($did),
				'name'     => $did,
				'nick'     => $did,
				'addr'     => $did,
				'rel'      => Contact::NOTHING,
			];

			$cid = Contact::insert($fields);
		} else {
			$cid = $contact['id'];
		}

		$this->updateContactByDID($did, $contact_uid);

		return Contact::getById($cid);
	}

	/**
	 * Get the profile link for a given DID and user ID
	 *
	 * @param string  $did The contact DID
	 * @param integer $uid User ID to get the web for (0 for global)
	 * @return string Profile link
	 */
	public function getProfileLink(string $did, int $uid = 0): string
	{
		$web       = $this->atprotocol->getWebForUser($uid);
		$frontends = $this->config->get('atprotocol', 'frontends');
		if ($web && is_array($frontends) && isset($frontends[$web])) {
			return str_replace('{did}', $did, $frontends[$web][1]);
		}
		return '';
	}
}
