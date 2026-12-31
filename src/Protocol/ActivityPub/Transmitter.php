<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Protocol\ActivityPub;

use DateTime;
use DateTimeZone;
use Friendica\App;
use Friendica\Content\Feature;
use Friendica\Content\Smilies;
use Friendica\Content\Text\BBCode;
use Friendica\Core\Cache\Enum\Duration;
use Friendica\Core\Protocol;
use Friendica\Core\System;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\APContact;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Photo;
use Friendica\Model\Post;
use Friendica\Model\Tag;
use Friendica\Model\User;
use Friendica\Network\HTTPException;
use Friendica\Protocol\Activity;
use Friendica\Protocol\ActivityPub;
use Friendica\Protocol\Relay;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\EmojiReaction;
use Friendica\Util\HTTPSignature;
use Friendica\Util\LDSignature;
use Friendica\Util\Map;
use Friendica\Util\Network;
use Friendica\Util\Strings;
use Friendica\Util\XML;
use GuzzleHttp\Psr7\Uri;
use Friendica\Content\Post\Entity\PostMedia;

/**
 * ActivityPub Transmitter Protocol class
 *
 * To-Do:
 * @todo Undo Announce
 */
class Transmitter
{
	public const CACHEKEY_FEATURED = 'transmitter:getFeatured:';
	public const CACHEKEY_CONTACTS = 'transmitter:getContacts:';

	/**
	 * Add relay servers to the list of inboxes
	 *
	 * @param array $inboxes
	 * @return array inboxes with added relay servers
	 */
	public static function addRelayServerInboxes(array $inboxes = []): array
	{
		foreach (Relay::getList(['inbox']) as $contact) {
			$inboxes[$contact['inbox']] = $contact['inbox'];
		}

		if (DI::config()->get('system', 'relay_auto_subscribe_tags')) {
			$inboxes['https://tags.pub/user/_____relay_____/inbox'] = 'https://tags.pub/user/_____relay_____/inbox';
		}

		return $inboxes;
	}

	/**
	 * Add relay servers to the list of inboxes
	 *
	 * @param array $inboxes
	 * @return array inboxes with added relay servers
	 */
	public static function addRelayServerInboxesForItem(int $item_id, array $inboxes = []): array
	{
		$item = Post::selectFirst(['uid'], ['id' => $item_id]);
		if (empty($item)) {
			return $inboxes;
		}

		$relays = Relay::getDirectRelayList($item_id);
		if (empty($relays)) {
			return $inboxes;
		}

		foreach ($relays as $relay) {
			$contact                    = Contact::getByURLForUser($relay['url'], $item['uid'], false, ['id']);
			$inboxes[$relay['batch']][] = $contact['id'] ?? 0;
		}
		return $inboxes;
	}

	/**
	 * Add the inboxes of the remote voters of a local poll, so they get the current counts
	 * even when they don't follow the author. Voters that aren't allowed to see the poll anymore are skipped.
	 *
	 * @param array $item    Post with the fields uri-id, uid, origin, private, gravity and post-type
	 * @param array $inboxes Inboxes with the contact ids that are delivered to
	 * @return array Inboxes with the contact ids
	 * @throws \Exception
	 */
	public static function addPollVoterInboxes(array $item, array $inboxes = []): array
	{
		if (empty($item['origin']) || ($item['gravity'] != Item::GRAVITY_PARENT) || (($item['post-type'] ?? 0) != Item::PT_POLL)) {
			return $inboxes;
		}

		foreach (DI::pollVoting()->getAllowedVoterIds($item['uri-id']) as $voterId) {
			$voter = Contact::getById($voterId, ['url']);
			if (empty($voter['url']) || Contact::isLocal($voter['url']) || Network::isUriBlocked(new Uri($voter['url']))) {
				continue;
			}

			// Voters on non public polls aren't necessarily addressed, so they get it in their own inbox
			$profile = APContact::getByURL($voter['url'], false);
			$target  = (($item['private'] ?? Item::PRIVATE) == Item::PUBLIC ? ($profile['sharedinbox'] ?? '') : '') ?: ($profile['inbox'] ?? '');
			if (empty($target) || self::archivedInbox($target)) {
				continue;
			}

			$contact = Contact::getByURLForUser($voter['url'], $item['uid'], false, ['id']);
			if (!in_array($contact['id'] ?? 0, $inboxes[$target] ?? [])) {
				$inboxes[$target][] = $contact['id'] ?? 0;
			}
		}

		return $inboxes;
	}

	/**
	 * Subscribe to a relay and updates contact on success
	 *
	 * @param string $url Subscribe actor url
	 * @return bool success
	 */
	public static function sendRelayFollow(string $url): bool
	{
		$contact = Contact::getByURL($url);
		if (empty($contact)) {
			return false;
		}

		$activity_id = self::activityIDFromContact($contact['id']);
		$success     = self::sendActivity('Follow', $url, 0, $activity_id);
		if ($success) {
			Contact::update(['rel' => Contact::FRIEND], ['id' => $contact['id']]);
		}

		return $success;
	}

	/**
	 * Unsubscribe from a relay and updates contact on success or forced
	 *
	 * @param string $url   Subscribe actor url
	 * @param bool   $force Set the relay status as non follower even if unsubscribe hadn't worked
	 * @return bool success
	 */
	public static function sendRelayUndoFollow(string $url, bool $force = false): bool
	{
		$contact = Contact::getByURL($url);
		if (empty($contact)) {
			return false;
		}

		$success = self::sendContactUndo($url, $contact['id'], User::getSystemAccount());

		if ($success || $force) {
			Contact::update(['rel' => Contact::NOTHING], ['id' => $contact['id']]);
		}

		return $success;
	}

	/**
	 * Collects a list of contacts of the given owner
	 *
	 * @param array   $owner     Owner array
	 * @param array   $rel       The relevant value(s) contact.rel should match
	 * @param string  $module    The name of the relevant AP endpoint module (followers|following)
	 * @param integer $page      Page number
	 * @param string  $requester URL of the requester
	 * @param boolean $nocache   Wether to bypass caching
	 * @return array of owners
	 * @throws \Exception
	 */
	public static function getContacts(array $owner, array $rel, string $module, ?int $page = null, ?string $requester = null, bool $nocache = false): array
	{
		if (empty($page)) {
			$cachekey = self::CACHEKEY_CONTACTS . $module . ':' . $owner['uid'];
			$result   = DI::cache()->get($cachekey);
			if (!$nocache && !is_null($result)) {
				return $result;
			}
		}

		$parameters = [
			'rel'     => $rel,
			'uid'     => $owner['uid'],
			'self'    => false,
			'deleted' => false,
			'hidden'  => false,
			'archive' => false,
			'pending' => false,
			'blocked' => false,
		];

		$condition = DBA::mergeConditions($parameters, ["`url` IN (SELECT `url` FROM `apcontact`)"]);

		$total = DBA::count('contact', $condition);

		$modulePath = '/' . $module . '/';

		$data               = ['@context' => ActivityPub::CONTEXT];
		$data['id']         = DI::baseUrl() . $modulePath . $owner['nickname'];
		$data['type']       = 'OrderedCollection';
		$data['totalItems'] = $total;

		if (!empty($page)) {
			$data['id'] .= '?' . http_build_query(['page' => $page]);
		}

		// When we hide our friends we will only show the pure number but don't allow more.
		$show_contacts = ActivityPub::isAcceptedRequester($owner['uid']) && empty($owner['hide-friends']);

		// Allow fetching the contact list when the requester is part of the list.
		if (($owner['page-flags'] == User::PAGE_FLAGS_PRVGROUP) && !empty($requester)) {
			$show_contacts = DBA::exists('contact', ['nurl' => Strings::normaliseLink($requester), 'uid' => $owner['uid'], 'blocked' => false]);
		}

		if (!$show_contacts) {
			if (!empty($cachekey)) {
				DI::cache()->set($cachekey, $data, Duration::DAY);
			}

			return $data;
		}

		if (empty($page)) {
			$data['first'] = DI::baseUrl() . $modulePath . $owner['nickname'] . '?page=1';
		} else {
			$data['type'] = 'OrderedCollectionPage';
			$list         = [];

			$contacts = DBA::select('contact', ['url'], $condition, ['limit' => [($page - 1) * 100, 100]]);
			while ($contact = DBA::fetch($contacts)) {
				$list[] = $contact['url'];
			}
			DBA::close($contacts);

			if (count($list) == 100) {
				$data['next'] = DI::baseUrl() . $modulePath . $owner['nickname'] . '?page=' . ($page + 1);
			}

			$data['partOf'] = DI::baseUrl() . $modulePath . $owner['nickname'];

			$data['orderedItems'] = $list;
		}

		if (!empty($cachekey)) {
			DI::cache()->set($cachekey, $data, Duration::DAY);
		}

		return $data;
	}

	/**
	 * Public posts for the given owner
	 *
	 * @param array   $owner   Owner array
	 * @param integer $page    Page number
	 * @param boolean $nocache Wether to bypass caching
	 *
	 * @return array of posts
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function getFeatured(array $owner, ?int $page = null, bool $nocache = false): array
	{
		if (empty($page)) {
			$cachekey = self::CACHEKEY_FEATURED . $owner['uid'];
			$result   = DI::cache()->get($cachekey);
			if (!$nocache && !is_null($result)) {
				return $result;
			}
		}

		$owner_cid = Contact::getIdForURL($owner['url'], 0, false);

		$condition = [
			"`uri-id` IN (SELECT `uri-id` FROM `collection-view` WHERE `cid` = ? AND `type` = ?)",
			$owner_cid, Post\Collection::FEATURED,
		];

		$condition = DBA::mergeConditions($condition, [
			'uid'            => $owner['uid'],
			'author-id'      => $owner_cid,
			'private'        => [Item::PUBLIC, Item::UNLISTED],
			'gravity'        => [Item::GRAVITY_PARENT, Item::GRAVITY_COMMENT],
			'network'        => Protocol::FEDERATED,
			'parent-network' => Protocol::FEDERATED,
			'origin'         => true,
			'deleted'        => false,
			'visible'        => true,
		]);

		$count = Post::count($condition);

		$data               = ['@context' => ActivityPub::CONTEXT];
		$data['id']         = DI::baseUrl() . '/featured/' . $owner['nickname'];
		$data['type']       = 'OrderedCollection';
		$data['totalItems'] = $count;

		if (!empty($page)) {
			$data['id'] .= '?' . http_build_query(['page' => $page]);
		}

		if (empty($page)) {
			$items = Post::select(['id'], $condition, ['limit' => 20, 'order' => ['created' => true]]);
		} else {
			$data['type'] = 'OrderedCollectionPage';
			$items        = Post::select(['id'], $condition, ['limit' => [($page - 1) * 20, 20], 'order' => ['created' => true]]);
		}
		$list = [];

		while ($item = Post::fetch($items)) {
			$activity = self::createActivityFromItem($item['id'], true);
			if (!empty($activity)) {
				$list[] = $activity;
			}
		}
		DBA::close($items);

		if (count($list) == 20) {
			$data['next'] = DI::baseUrl() . '/featured/' . $owner['nickname'] . '?page=' . ($page + 1);
		}

		if (!empty($page)) {
			$data['partOf'] = DI::baseUrl() . '/featured/' . $owner['nickname'];
		}

		$data['orderedItems'] = $list;

		if (!empty($cachekey)) {
			DI::cache()->set($cachekey, $data, Duration::DAY);
		}

		return $data;
	}

	/**
	 * Return the service array containing information the used software and its url
	 *
	 * @return array with service data
	 */
	public static function getService(): array
	{
		return [
			'id'   => (string) DI::baseUrl() . '/friendica',
			'type' => 'Application',
			'name' => App::PLATFORM . " '" . App::CODENAME . "' " . App::version() . '-' . DB_UPDATE_VERSION,
			'url'  => (string) DI::baseUrl(),
		];
	}

	/**
	 * Return the ActivityPub profile of the given user
	 *
	 * @param int  $uid  User ID
	 * @param bool $full If not full, only the basic information is returned
	 * @return array with profile data
	 * @throws HTTPException\NotFoundException
	 * @throws HTTPException\InternalServerErrorException
	 */
	public static function getProfile(int $uid, bool $full = true): array
	{
		$owner = User::getOwnerDataById($uid);
		if (!isset($owner['id'])) {
			DI::logger()->error('Unable to find owner data for uid', ['uid' => $uid]);
			throw new HTTPException\NotFoundException('User not found.');
		}

		$data       = ['@context' => ActivityPub::CONTEXT];
		$data['id'] = $owner['url'];

		if (!empty($owner['guid'])) {
			$data['diaspora:guid'] = $owner['guid'];
		}

		$data['type'] = ActivityPub::ACCOUNT_TYPES[$owner['account-type']];

		if ($uid != 0) {
			$data['following'] = DI::baseUrl() . '/following/' . $owner['nick'];
			$data['followers'] = DI::baseUrl() . '/followers/' . $owner['nick'];
			$data['inbox']     = DI::baseUrl() . '/inbox/' . $owner['nick'];
			$data['outbox']    = DI::baseUrl() . '/outbox/' . $owner['nick'];
			$data['featured']  = DI::baseUrl() . '/featured/' . $owner['nick'];
		} else {
			$data['inbox']  = DI::baseUrl() . '/friendica/inbox';
			$data['outbox'] = DI::baseUrl() . '/friendica/outbox';
		}

		$data['preferredUsername'] = $owner['nick'];
		$data['name']              = $full ? $owner['name'] : $owner['nick'];

		if ($full && !empty($owner['country-name'] . $owner['region'] . $owner['locality'])) {
			$data['vcard:hasAddress'] = [
				'@type'        => 'vcard:Home', 'vcard:country-name' => $owner['country-name'],
				'vcard:region' => $owner['region'], 'vcard:locality' => $owner['locality'],
			];
		}

		if ($full && !empty($owner['about'])) {
			$data['summary'] = BBCode::convertForUriId($owner['uri-id'] ?? 0, $owner['about'], BBCode::EXTERNAL);
		}

		if ($full && (!empty($owner['xmpp']) || !empty($owner['matrix']))) {
			$data['vcard:hasInstantMessage'] = [];

			if (!empty($owner['xmpp'])) {
				$data['vcard:hasInstantMessage'][] = 'xmpp:' . $owner['xmpp'];
			}
			if (!empty($owner['matrix'])) {
				$data['vcard:hasInstantMessage'][] = 'matrix:' . $owner['matrix'];
			}
		}

		// Groups are presented by their thread overview
		if ($owner['account-type'] == User::ACCOUNT_TYPE_COMMUNITY) {
			$data['url'] = DI::baseUrl() . '/group/' . $owner['nick'];
		} else {
			$data['url'] = $owner['url'];
		}

		$data['manuallyApprovesFollowers'] = in_array($owner['page-flags'], [User::PAGE_FLAGS_NORMAL, User::PAGE_FLAGS_PRVGROUP]);
		$data['discoverable']              = (bool) $owner['net-publish'] && $full;
		$data['indexable']                 = (bool) $owner['net-publish'] && $full;
		$data['publicKey']                 = [
			'id'           => $owner['url'] . '#main-key',
			'owner'        => $owner['url'],
			'publicKeyPem' => $owner['pubkey'],
		];
		$data['endpoints'] = ['sharedInbox' => DI::baseUrl() . '/inbox'];
		if ($full && $uid != 0) {
			$data['icon'] = ['type' => 'Image', 'url' => User::getAvatarUrl($owner)];

			$resourceid = Photo::ridFromURI($owner['photo']);
			if (!empty($resourceid)) {
				$photo = Photo::selectFirst(['type'], ["resource-id" => $resourceid]);
				if (!empty($photo['type'])) {
					$data['icon']['mediaType'] = $photo['type'];
				}
			}

			if (!empty($owner['header'])) {
				$data['image'] = ['type' => 'Image', 'url' => Contact::getHeaderUrlForId($owner['id'], '', $owner['updated'])];

				$resourceid = Photo::ridFromURI($owner['header']);
				if (!empty($resourceid)) {
					$photo = Photo::selectFirst(['type'], ["resource-id" => $resourceid]);
					if (!empty($photo['type'])) {
						$data['image']['mediaType'] = $photo['type'];
					}
				}
			}

			$custom_fields = [];

			foreach (DI::profileField()->selectByContactId(0, $uid) as $profile_field) {
				$custom_fields[] = [
					'type'  => 'PropertyValue',
					'name'  => $profile_field->label,
					'value' => BBCode::convertForUriId($owner['uri-id'], $profile_field->value),
				];
			};

			if (!empty($custom_fields)) {
				$data['attachment'] = $custom_fields;
			}
		}

		$data['generator'] = self::getService();

		// tags: https://kitty.town/@inmysocks/100656097926961126.json
		return $data;
	}

	/**
	 * Get a minimal actor array for the C2S API
	 *
	 * @param integer $cid
	 * @return array
	 */
	private static function getActorArrayByCid(int $cid): array
	{
		$contact = Contact::getById($cid);
		$data    = [
			'id'                        => $contact['url'],
			'type'                      => $data['type'] = ActivityPub::ACCOUNT_TYPES[$contact['contact-type']],
			'url'                       => $contact['alias'],
			'preferredUsername'         => $contact['nick'],
			'name'                      => $contact['name'],
			'icon'                      => ['type' => 'Image', 'url' => Contact::getAvatarUrlForId($cid, '', $contact['updated'])],
			'image'                     => ['type' => 'Image', 'url' => Contact::getHeaderUrlForId($cid, '', $contact['updated'])],
			'manuallyApprovesFollowers' => (bool) $contact['manually-approve'],
			'discoverable'              => !$contact['unsearchable'],
			'indexable'                 => !$contact['unsearchable'],
		];

		if (empty($data['url'])) {
			$data['url'] = $data['id'];
		}

		return $data;
	}

	/**
	 * @param string $username
	 * @return array
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function getDeletedUser(string $username): array
	{
		return [
			'@context'  => ActivityPub::CONTEXT,
			'id'        => DI::baseUrl() . '/profile/' . $username,
			'type'      => 'Tombstone',
			'published' => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
			'updated'   => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
			'deleted'   => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
		];
	}

	/**
	 * Returns an array with permissions of the thread parent of the given item array
	 *
	 * @param array $item
	 *
	 * @return array with permissions
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function fetchPermissionBlockFromThreadParent(array $item, bool $is_group_thread): array
	{
		if (empty($item['thr-parent-id'])) {
			return [];
		}

		$parent = Post::selectFirstPost(['author-link'], ['uri-id' => $item['thr-parent-id']]);
		if (empty($parent)) {
			return [];
		}

		$permissions = [
			'to'       => [$parent['author-link']],
			'cc'       => [],
			'bto'      => [],
			'bcc'      => [],
			'audience' => [],
		];

		$parent_profile = APContact::getByURL($parent['author-link']);

		$item_profile = APContact::getByURL($item['author-link']);
		$exclude[]    = $item['author-link'];

		if ($item['gravity'] == Item::GRAVITY_PARENT) {
			$exclude[] = $item['owner-link'];
		}

		$type = [Tag::TO => 'to', Tag::CC => 'cc', Tag::BTO => 'bto', Tag::BCC => 'bcc', Tag::AUDIENCE => 'audience'];
		foreach (Tag::getByURIId($item['thr-parent-id'], [Tag::TO, Tag::CC, Tag::BTO, Tag::BCC, Tag::AUDIENCE]) as $receiver) {
			if (!empty($parent_profile['followers']) && $receiver['url'] == $parent_profile['followers'] && !empty($item_profile['followers'])) {
				if (!$is_group_thread) {
					$permissions[$type[$receiver['type']]][] = $item_profile['followers'];
				}
			} elseif (!in_array($receiver['url'], $exclude)) {
				$permissions[$type[$receiver['type']]][] = $receiver['url'];
			}
		}

		return $permissions;
	}

	/**
	 * Adds the receiver and the audience data of a single mention or audience term
	 *
	 * @param array   $term      Tag entry
	 * @param array   $item      Item array
	 * @param boolean $is_group  Is the item owner a group?
	 * @param array   $data      Permission data that is extended
	 * @param boolean $exclusive Is the post exclusively addressed to a group?
	 * @param boolean $mention   Is a group mentioned?
	 */
	private static function addTermReceiver(array $term, array $item, bool $is_group, array &$data, bool &$exclusive, bool &$mention)
	{
		$profile = APContact::getByURL($term['url'], false);
		if (empty($profile)) {
			return;
		}

		if (($term['type'] == Tag::AUDIENCE) && ($profile['type'] == 'Group')) {
			$data['audience'][] = $profile['url'];
			// A starting post that is addressed to a group via the audience is handled like an exclusive mention
			if (!$is_group && ($item['gravity'] == Item::GRAVITY_PARENT) && !empty($profile['followers'])) {
				$exclusive    = true;
				$data['cc'][] = $profile['followers'];
				DI::logger()->debug('Group post via audience', ['uri-id' => $item['uri-id'], 'group' => $profile['url']]);
			}
		}
		if ($term['type'] == Tag::EXCLUSIVE_MENTION) {
			$exclusive = true;
			if (!empty($profile['followers']) && ($profile['type'] == 'Group')) {
				$data['cc'][]       = $profile['followers'];
				$data['audience'][] = $profile['url'];
			}
		} elseif (($term['type'] == Tag::MENTION) && ($profile['type'] == 'Group')) {
			$mention = true;
		}
		$data['to'][] = $profile['url'];
	}

	/**
	 * Creates an array of permissions from an item thread
	 *
	 * @param array   $item             Item array
	 * @param boolean $blindcopy        addressing via "bcc" or "cc"?
	 * @param integer $last_id          Last item id for adding receivers
	 *
	 * @return array with permission data
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function createPermissionBlockForItem(array $item, bool $blindcopy, int $last_id = 0): array
	{
		if ($last_id == 0) {
			$last_id = $item['id'];
		}

		$always_bcc = false;
		$is_group   = false;
		$follower   = '';
		$exclusive  = false;
		$mention    = false;
		$audience   = [];
		$owner      = false;

		// Check if we should always deliver our stuff via BCC
		if (!empty($item['uid'])) {
			$owner = User::getOwnerDataById($item['uid']);
			if (is_array($owner)) {
				$always_bcc = $owner['hide-friends'];
				$is_group   = ($owner['account-type'] == User::ACCOUNT_TYPE_COMMUNITY);

				$profile  = APContact::getByURL($owner['url'], false);
				$follower = $profile['followers'] ?? '';
			}
		}

		if (DI::config()->get('system', 'ap_always_bcc')) {
			$always_bcc = true;
		}

		$parent = Post::selectFirst(['causer-link', 'post-reason'], ['id' => $item['parent']]);
		if (!empty($parent) && ($parent['post-reason'] == Item::PR_ANNOUNCEMENT) && !empty($parent['causer-link'])) {
			$profile         = APContact::getByURL($parent['causer-link'], false);
			$is_group_thread = isset($profile['type']) && $profile['type'] == 'Group';
		} else {
			$is_group_thread = false;
		}

		if (!$is_group) {
			$parent_tags = Tag::getByURIId($item['parent-uri-id'], [Tag::AUDIENCE, Tag::MENTION]);
			if (!empty($parent_tags)) {
				$is_group_thread = false;
				foreach ($parent_tags as $tag) {
					if ($tag['type'] != Tag::AUDIENCE) {
						continue;
					}
					$profile = APContact::getByURL($tag['url'], false);
					if (!empty($profile) && ($profile['type'] == 'Group')) {
						$audience[]      = $tag['url'];
						$is_group_thread = true;
					}
				}
				if ($is_group_thread) {
					foreach ($parent_tags as $tag) {
						if (($tag['type'] == Tag::MENTION) && in_array($tag['url'], $audience)) {
							$mention = true;
						}
					}
					$exclusive = !$mention;
				}
			} elseif ($is_group_thread) {
				foreach (Tag::getByURIId($item['parent-uri-id'], [Tag::MENTION, Tag::EXCLUSIVE_MENTION]) as $term) {
					$profile = APContact::getByURL($term['url'], false);
					if (!empty($profile) && ($profile['type'] == 'Group')) {
						if ($term['type'] == Tag::EXCLUSIVE_MENTION) {
							$audience[] = $term['url'];
							$exclusive  = true;
						} elseif ($term['type'] == Tag::MENTION) {
							$mention = true;
						}
					}
				}
			}
		} else {
			$audience[] = $owner['url'];
		}

		$data = ['to' => [], 'cc' => [], 'bto' => [], 'bcc' => [], 'audience' => $audience];

		if ($item['gravity'] == Item::GRAVITY_PARENT) {
			$actor_profile = APContact::getByURL($item['owner-link']);
		} else {
			$actor_profile = APContact::getByURL($item['author-link']);
		}

		$terms = Tag::getByURIId($item['uri-id'], [Tag::MENTION, Tag::IMPLICIT_MENTION, Tag::EXCLUSIVE_MENTION, Tag::AUDIENCE]);

		if ($item['private'] != Item::PRIVATE) {
			// Directly mention the original author upon a quoted reshare.
			// Else just ensure that the original author receives the reshare.
			$announce = self::getAnnounceArray($item);
			if (!empty($announce['comment'])) {
				$data['to'][] = $announce['actor']['url'];
			} elseif (!empty($announce)) {
				$data['cc'][] = $announce['actor']['url'];
			}

			if (!$exclusive) {
				$data = array_merge_recursive($data, self::fetchPermissionBlockFromThreadParent($item, $is_group_thread));
			}

			// Check if the item is completely public or unlisted
			if ($item['private'] == Item::PUBLIC) {
				$data['to'][] = ActivityPub::PUBLIC_COLLECTION;
			} else {
				$data['cc'][] = ActivityPub::PUBLIC_COLLECTION;
			}

			foreach ($terms as $term) {
				self::addTermReceiver($term, $item, $is_group, $data, $exclusive, $mention);
			}
			if (!$exclusive && ($item['private'] == Item::UNLISTED) && !empty($actor_profile['followers'])) {
				$data['to'][] = $actor_profile['followers'];
			}
		} else {
			$receiver_list = Item::enumeratePermissions($item, true, false);

			foreach ($terms as $term) {
				$cid = Contact::getIdForURL($term['url'], $item['uid']);
				if (!empty($cid) && in_array($cid, $receiver_list)) {
					$contact = DBA::selectFirst('contact', ['url', 'network', 'protocol', 'gsid'], ['id' => $cid, 'network' => Protocol::FEDERATED]);
					if (!DBA::isResult($contact)) {
						continue;
					}

					self::addTermReceiver($term, $item, $is_group, $data, $exclusive, $mention);
				}
			}

			if ($mention) {
				$exclusive = false;
			}

			if ($is_group && !$exclusive && !empty($follower)) {
				$data['cc'][] = $follower;
			} elseif (!$exclusive) {
				foreach ($receiver_list as $receiver) {
					if ($receiver == -1) {
						if (!empty($actor_profile['followers'])) {
							$data['to'][] = $actor_profile['followers'];
						}
						continue;
					}

					$contact = DBA::selectFirst('contact', ['url', 'hidden', 'network', 'protocol', 'gsid'], ['id' => $receiver, 'network' => Protocol::FEDERATED]);
					if (!DBA::isResult($contact)) {
						continue;
					}

					if (!empty($profile = APContact::getByURL($contact['url'], false))) {
						if ($contact['hidden'] || $always_bcc) {
							$data['bcc'][] = $profile['url'];
						} else {
							$data['cc'][] = $profile['url'];
						}
					}
				}
			}
		}

		if (!empty($item['parent']) && (!$exclusive || ($item['private'] == Item::PRIVATE))) {
			if ($item['private'] == Item::PRIVATE || $item['gravity'] == Item::GRAVITY_ACTIVITY) {
				$condition = ['parent' => $item['parent'], 'uri-id' => $item['thr-parent-id']];
			} else {
				$condition = ['parent' => $item['parent']];
			}
			$parents = Post::select(['id', 'author-link', 'owner-link', 'gravity', 'uri'], $condition, ['order' => ['id']]);
			while ($parent = Post::fetch($parents)) {
				if ($parent['gravity'] == Item::GRAVITY_PARENT) {
					$profile = APContact::getByURL($parent['owner-link'], false);
					if (!empty($profile)) {
						if ($item['gravity'] != Item::GRAVITY_PARENT) {
							// Comments to groups are directed to the group
							// But comments to groups aren't directed to the followers collection
							// This rule is only valid when the actor isn't the group.
							// The group needs to transmit their content to their followers.
							if (($profile['type'] == 'Group') && ($profile['url'] != ($actor_profile['url'] ?? ''))) {
								$data['to'][] = $profile['url'];
							} else {
								// Event participation (Accept/Reject/TentativeAccept) must be directly addressed to the event organizer
								if (in_array($item['verb'] ?? '', [Activity::ATTEND, Activity::ATTENDNO, Activity::ATTENDMAYBE])) {
									$data['to'][] = $profile['url'];
								} else {
									$data['cc'][] = $profile['url'];
								}
								if (($item['private'] != Item::PRIVATE) && !empty($actor_profile['followers']) && (!$exclusive || !$is_group_thread)) {
									$data['cc'][] = $actor_profile['followers'];
								}
							}
						} elseif (!$exclusive && !$is_group_thread) {
							// Public thread parent post always are directed to the followers.
							if (($item['private'] != Item::PRIVATE) && !empty($actor_profile['followers'])) {
								$data['cc'][] = $actor_profile['followers'];
							}
						}
					}
				}

				// Don't include data from future posts
				if ($parent['id'] >= $last_id) {
					continue;
				}

				$profile = APContact::getByURL($parent['author-link'], false);
				if (!empty($profile)) {
					if (($profile['type'] == 'Group') || ($parent['uri'] == $item['thr-parent'])) {
						$data['to'][] = $profile['url'];
					} else {
						$data['bto'][] = $profile['url'];
					}
				}
			}
			DBA::close($parents);
		}

		if (!empty($item['quote-uri-id']) && in_array($item['private'], [Item::PUBLIC, Item::UNLISTED])) {
			$quoted = Post::selectFirst(['author-link'], ['uri-id' => $item['quote-uri-id']]);
			if (!empty($quoted['author-link'])) {
				$profile = APContact::getByURL($quoted['author-link'], false);
				if (!empty($profile)) {
					$data['cc'][] = $profile['url'];
				}
			}
		}

		// Comments in a group thread always address the group and the author of the post we reply to via "cc"
		if (!empty($audience) && ($item['gravity'] == Item::GRAVITY_COMMENT)) {
			$data = self::addGroupCommentReceivers($item, $audience, $data);
		}

		$data = self::filterReceiverData($data, $item['author-link']);

		$receivers = ['to' => array_values($data['to']), 'cc' => array_values($data['cc']), 'bto' => array_values($data['bto']), 'bcc' => array_values($data['bcc']), 'audience' => array_values($data['audience'])];

		if (!$blindcopy) {
			unset($receivers['bto']);
			unset($receivers['bcc']);
		}

		if (!$blindcopy && count($receivers['audience']) == 1) {
			$receivers['audience'] = $receivers['audience'][0];
		} elseif (!$receivers['audience']) {
			unset($receivers['audience']);
		}

		return $receivers;
	}

	/**
	 * Comments in a group thread always address the group and the author of the post we reply to via "cc"
	 *
	 * @param array $item
	 * @param array $audience
	 * @param array $data
	 * @return array
	 */
	private static function addGroupCommentReceivers(array $item, array $audience, array $data): array
	{
		foreach ($audience as $group_url) {
			$data['cc'][] = $group_url;
		}

		$thr_parent = Post::selectFirst(['author-link'], ['uri-id' => $item['thr-parent-id']]);
		if (!empty($thr_parent['author-link'])) {
			$profile = APContact::getByURL($thr_parent['author-link'], false);
			if (!empty($profile['url'])) {
				$data['cc'][] = $profile['url'];
			}
		}

		return $data;
	}

	private static function filterReceiverData(array $data, string $author_link): array
	{
		$data['to']       = array_unique($data['to']);
		$data['cc']       = array_unique($data['cc']);
		$data['bto']      = array_unique($data['bto']);
		$data['bcc']      = array_unique($data['bcc']);
		$data['audience'] = array_unique($data['audience']);

		if (($key = array_search($author_link, $data['to'])) !== false) {
			unset($data['to'][$key]);
		}

		if (($key = array_search($author_link, $data['cc'])) !== false) {
			unset($data['cc'][$key]);
		}

		if (($key = array_search($author_link, $data['bto'])) !== false) {
			unset($data['bto'][$key]);
		}

		if (($key = array_search($author_link, $data['bcc'])) !== false) {
			unset($data['bcc'][$key]);
		}

		foreach ($data['to'] as $to) {
			if (($key = array_search($to, $data['cc'])) !== false) {
				unset($data['cc'][$key]);
			}

			if (($key = array_search($to, $data['bto'])) !== false) {
				unset($data['bto'][$key]);
			}

			if (($key = array_search($to, $data['bcc'])) !== false) {
				unset($data['bcc'][$key]);
			}
		}

		foreach ($data['cc'] as $cc) {
			if (($key = array_search($cc, $data['bto'])) !== false) {
				unset($data['bto'][$key]);
			}

			if (($key = array_search($cc, $data['bcc'])) !== false) {
				unset($data['bcc'][$key]);
			}
		}

		foreach ($data['bcc'] as $cc) {
			if (($key = array_search($cc, $data['bto'])) !== false) {
				unset($data['bto'][$key]);
			}
		}

		return $data;
	}

	/**
	 * Store the receivers for the given item
	 *
	 * @param array $item
	 * @return array List of receiers
	 */
	public static function storeReceiversForItem(array $item): array
	{
		$receivers = self::createPermissionBlockForItem($item, true);
		if (empty($receivers)) {
			return [];
		}

		foreach (['to' => Tag::TO, 'cc' => Tag::CC, 'bto' => Tag::BTO, 'bcc' => Tag::BCC, 'audience' => Tag::AUDIENCE] as $element => $type) {
			if (!empty($receivers[$element])) {
				foreach ($receivers[$element] as $receiver) {
					if ($receiver == ActivityPub::PUBLIC_COLLECTION) {
						$name = Receiver::PUBLIC_COLLECTION;
					} else {
						$name = trim(parse_url((string) $receiver, PHP_URL_PATH), '/');
					}
					Tag::store($item['uri-id'], $type, $name, $receiver);
				}
			}
		}
		return $receivers;
	}

	/**
	 * Get a list of receivers for the provided uri-id
	 */
	public static function getReceiversForUriId(int $uri_id, bool $blindcopy): array
	{
		$tags = Tag::getByURIId($uri_id, [Tag::TO, Tag::CC, Tag::BTO, Tag::BCC, Tag::AUDIENCE]);
		if (empty($tags)) {
			DI::logger()->debug('No receivers found', ['uri-id' => $uri_id]);
			$post = Post::selectFirst(Item::DELIVER_FIELDLIST, ['uri-id' => $uri_id, 'origin' => true]);
			if (!empty($post)) {
				ActivityPub\Transmitter::storeReceiversForItem($post);
				$tags = Tag::getByURIId($uri_id, [Tag::TO, Tag::CC, Tag::BTO, Tag::BCC, Tag::AUDIENCE]);
				DI::logger()->debug('Receivers are created', ['uri-id' => $uri_id, 'receivers' => count($tags)]);
			} else {
				DI::logger()->debug('Origin item not found', ['uri-id' => $uri_id]);
			}
		}

		$receivers = [
			'to'       => [],
			'cc'       => [],
			'bto'      => [],
			'bcc'      => [],
			'audience' => [],
		];

		foreach ($tags as $receiver) {
			switch ($receiver['type']) {
				case Tag::TO:
					$receivers['to'][] = $receiver['url'];
					break;
				case Tag::CC:
					$receivers['cc'][] = $receiver['url'];
					break;
				case Tag::BTO:
					$receivers['bto'][] = $receiver['url'];
					break;
				case Tag::BCC:
					$receivers['bcc'][] = $receiver['url'];
					break;
				case Tag::AUDIENCE:
					$receivers['audience'][] = $receiver['url'];
					break;
			}
		}

		if (!$blindcopy) {
			unset($receivers['bto']);
			unset($receivers['bcc']);
		}

		if (!$blindcopy && count($receivers['audience']) == 1) {
			$receivers['audience'] = $receivers['audience'][0];
		} elseif (!$receivers['audience']) {
			unset($receivers['audience']);
		}

		return $receivers;
	}

	/**
	 * Check if an inbox is archived
	 *
	 * @param string $url Inbox url
	 * @return boolean "true" if inbox is archived
	 */
	public static function archivedInbox(string $url): bool
	{
		return DBA::exists('inbox-status', ['url' => $url, 'archive' => true]);
	}

	/**
	 * Fetches a list of inboxes of followers of a given user
	 *
	 * @param integer $uid      User ID
	 * @return array of follower inboxes
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function fetchTargetInboxesforUser(int $uid): array
	{
		$condition = [
			'uid'     => $uid,
			'self'    => false,
			'archive' => false,
			'pending' => false,
			'blocked' => false,
			'network' => Protocol::FEDERATED,
		];

		if (!empty($uid)) {
			$condition['rel'] = [Contact::FOLLOWER, Contact::FRIEND];
		}

		return self::addInboxesForCondition($condition, []);
	}

	/**
	 * Fetch inboxes for a list of contacts
	 *
	 * @param array $recipients
	 * @param array $inboxes
	 * @return array
	 */
	public static function addInboxesForRecipients(array $recipients, array $inboxes): array
	{
		return self::addInboxesForCondition(['id' => $recipients], $inboxes);
	}

	/**
	 * Get a list of inboxes for a given contact condition
	 *
	 * @param array $condition
	 * @param array $inboxes
	 * @return array
	 */
	private static function addInboxesForCondition(array $condition, array $inboxes): array
	{
		$condition = DBA::mergeConditions($condition, ["(`ap-inbox` IS NOT NULL OR `ap-sharedinbox` IS NOT NULL)"]);

		$accounts = DBA::select('account-user-view', ['id', 'url', 'ap-inbox', 'ap-sharedinbox'], $condition);
		while ($account = DBA::fetch($accounts)) {
			if (!empty($account['ap-sharedinbox']) && !Contact::isLocal($account['url'])) {
				$target = $account['ap-sharedinbox'];
			} elseif (!empty($account['ap-inbox'])) {
				$target = $account['ap-inbox'];
			} else {
				continue;
			}
			if (!Transmitter::archivedInbox($target) && (empty($inboxes[$target]) || !in_array($account['id'], $inboxes[$target]))) {
				$inboxes[$target][] = $account['id'];
			}
		}
		return $inboxes;
	}

	/**
	 * Fetches an array of inboxes for the given item and user
	 *
	 * @param array   $item     Item array
	 * @param integer $uid      User ID
	 * @return array with inboxes
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function fetchTargetInboxes(array $item, int $uid): array
	{
		$permissions = self::getReceiversForUriId($item['uri-id'], true);
		if (empty($permissions)) {
			return [];
		}

		$inboxes = [];

		if ($item['gravity'] == Item::GRAVITY_ACTIVITY) {
			$item_profile = APContact::getByURL($item['author-link'], false);
		} else {
			$item_profile = APContact::getByURL($item['owner-link'], false);
		}

		if (empty($item_profile)) {
			return [];
		}

		$profile_uid = User::getIdForURL($item_profile['url']);

		foreach (['to', 'cc', 'bto', 'bcc', 'audience'] as $element) {
			if (empty($permissions[$element])) {
				continue;
			}

			$blindcopy = in_array($element, ['bcc']);

			foreach ($permissions[$element] as $receiver) {
				if (empty($receiver) || Network::isUriBlocked(new Uri($receiver))) {
					continue;
				}

				if ($receiver == $item_profile['followers'] && ($uid == $profile_uid)) {
					$inboxes = array_merge_recursive($inboxes, self::fetchTargetInboxesforUser($uid));

					continue;
				}

				$profile = APContact::getByURL($receiver, false);

				if (!empty($profile)) {
					$contact = Contact::getByURLForUser($receiver, $uid, false, ['id']);

					if (empty($profile['sharedinbox']) || $blindcopy || Contact::isLocal($receiver)) {
						$target = $profile['inbox'];
					} else {
						$target = $profile['sharedinbox'];
					}
					if (!self::archivedInbox($target) && !in_array($contact['id'], $inboxes[$target] ?? [])) {
						$inboxes[$target][] = $contact['id'] ?? 0;
					}
				}
			}
		}

		return $inboxes;
	}

	/**
	 * Fetch the target inboxes for a given mail id
	 *
	 * @param integer $mail_id
	 * @return array
	 */
	public static function fetchTargetInboxesFromMail(int $mail_id): array
	{
		$mail = DBA::selectFirst('mail', ['contact-id'], ['id' => $mail_id]);
		if (!DBA::isResult($mail)) {
			return [];
		}

		$account = DBA::selectFirst('account-user-view', ['ap-inbox'], ['id' => $mail['contact-id']]);
		if (empty($account['ap-inbox'])) {
			return [];
		}

		return [$account['ap-inbox'] => [$mail['contact-id']]];
	}

	/**
	 * Creates an array in the structure of the item table for a given mail id
	 *
	 * @param integer $mail_id Mail id
	 * @return array
	 * @throws \Exception
	 */
	public static function getItemArrayFromMail(int $mail_id, bool $use_title = false): array
	{
		$mail = DBA::selectFirst('mail', [], ['id' => $mail_id]);
		if (!DBA::isResult($mail)) {
			return [];
		}

		$reply = DBA::selectFirst('mail', ['uri', 'uri-id', 'from-url'], ['parent-uri' => $mail['parent-uri'], 'reply' => false]);
		if (!DBA::isResult($reply)) {
			$reply = $mail;
		}

		// Making the post more compatible for Mastodon by:
		// - Making it a note and not an article (no title)
		// - Moving the title into the "summary" field that is used as a "content warning"

		if (!$use_title) {
			$mail['content-warning'] = $mail['title'];
			$mail['title']           = '';
		} else {
			$mail['content-warning'] = '';
		}
		$mail['sensitive']        = false;
		$mail['author-link']      = $mail['owner-link'] = $mail['from-url'];
		$mail['owner-id']         = $mail['author-id'];
		$mail['allow_cid']        = '<' . $mail['contact-id'] . '>';
		$mail['allow_gid']        = '';
		$mail['deny_cid']         = '';
		$mail['deny_gid']         = '';
		$mail['private']          = Item::PRIVATE;
		$mail['deleted']          = false;
		$mail['edited']           = $mail['created'];
		$mail['plink']            = DI::baseUrl() . '/message/' . $mail['id'];
		$mail['parent-uri']       = $reply['uri'];
		$mail['parent-uri-id']    = $reply['uri-id'];
		$mail['parent-author-id'] = Contact::getIdForURL($reply['from-url'], 0, false);
		$mail['gravity']          = ($mail['reply'] ? Item::GRAVITY_COMMENT : Item::GRAVITY_PARENT);
		$mail['event-type']       = '';
		$mail['language']         = '';
		$mail['parent']           = 0;

		return $mail;
	}

	/**
	 * Creates an activity array for a given mail id
	 *
	 * @param integer $mail_id
	 * @param boolean $object_mode Is the activity item is used inside another object?
	 *
	 * @return array of activity
	 * @throws \Exception
	 */
	public static function createActivityFromMail(int $mail_id, bool $object_mode = false): array
	{
		$mail = self::getItemArrayFromMail($mail_id);
		if (empty($mail)) {
			return [];
		}
		$object = self::createNote($mail);

		if (!$object_mode) {
			$data = ['@context' => ActivityPub::CONTEXT];
		} else {
			$data = [];
		}

		$data['id']         = $mail['uri'] . '/Create';
		$data['type']       = 'Create';
		$data['actor']      = $mail['author-link'];
		$data['published']  = DateTimeFormat::utc($mail['created'] . '+00:00', DateTimeFormat::ATOM);
		$data['instrument'] = self::getService();
		$data               = array_merge($data, self::createPermissionBlockForItem($mail, true));

		if (empty($data['to']) && !empty($data['cc'])) {
			$data['to'] = $data['cc'];
		}

		if (empty($data['to']) && !empty($data['bcc'])) {
			$data['to'] = $data['bcc'];
		}

		unset($data['cc']);
		unset($data['bcc']);
		unset($data['audience']);

		$object['to']  = $data['to'];
		$object['tag'] = [['type' => 'Mention', 'href' => $object['to'][0], 'name' => '']];

		unset($object['cc']);
		unset($object['bcc']);
		unset($object['audience']);

		$data['directMessage'] = true;

		$data['object'] = $object;

		$owner = User::getOwnerDataById($mail['uid']);

		if (!$object_mode && !empty($owner)) {
			return LDSignature::sign($data, $owner);
		} else {
			return $data;
		}
	}

	/**
	 * Check if the item is a local poll that has got votes or that has ended.
	 * Their vote counts are transmitted as an update without changing the post.
	 *
	 * @param array $item
	 * @return bool
	 * @throws \Exception
	 */
	private static function isUpdatedQuestion(array $item): bool
	{
		if (empty($item['origin']) || (($item['post-type'] ?? 0) != Item::PT_POLL)) {
			return false;
		}

		$question = Post\Question::getByURIId($item['uri-id'], ['voters', 'end-time']);
		if (empty($question)) {
			return false;
		}

		return ($question['voters'] > 0) || (($question['end-time'] > DBA::NULL_DATETIME) && ($question['end-time'] <= DateTimeFormat::utcNow()));
	}

	/**
	 * Returns the activity type of a given item
	 *
	 * @param array $item Item array
	 * @return string with activity type
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function getTypeOfItem(array $item): string
	{
		$reshared = false;

		// Only check for a reshare, if it is a real reshare and no quoted reshare
		if (str_starts_with((string) $item['body'], '[share')) {
			$announce = self::getAnnounceArray($item);
			$reshared = !empty($announce);
		}

		if ($reshared) {
			$type = 'Announce';
		} elseif ($item['verb'] == Activity::POST) {
			if (($item['created'] == $item['edited']) && !self::isUpdatedQuestion($item)) {
				$type = 'Create';
			} else {
				$type = 'Update';
			}
		} elseif ($item['verb'] == Activity::LIKE) {
			$type = 'Like';
		} elseif ($item['verb'] == Activity::DISLIKE) {
			$type = 'Dislike';
		} elseif ($item['verb'] == Activity::EMOJIREACT) {
			$type = 'EmojiReact';
		} elseif ($item['verb'] == Activity::ATTEND) {
			$type = 'Accept';
		} elseif ($item['verb'] == Activity::ATTENDNO) {
			$type = 'Reject';
		} elseif ($item['verb'] == Activity::ATTENDMAYBE) {
			$type = 'TentativeAccept';
		} elseif ($item['verb'] == Activity::FOLLOW) {
			$type = 'Follow';
		} elseif ($item['verb'] == Activity::TAG) {
			$type = 'Add';
		} elseif ($item['verb'] == Activity::ANNOUNCE) {
			$type = 'Announce';
		} else {
			$type = '';
		}

		return $type;
	}

	/**
	 * Creates the activity or fetches it from the cache
	 *
	 * @param integer $item_id           Item id
	 * @param boolean $force             Force new cache entry
	 * @param boolean $object_mode       true = Create the object, false = create the activity with the object
	 * @param boolean $announce_activity true = the announced object is the activity, false = we announce the object link
	 * @return array|false activity or false on failure
	 * @throws \Exception
	 */
	public static function createCachedActivityFromItem(int $item_id, bool $force = false, bool $object_mode = false, $announce_activity = false)
	{
		$cachekey = 'APDelivery:createActivity:' . $item_id . ':' . (int) $object_mode . ':' . (int) $announce_activity;

		if (!$force) {
			$data = DI::cache()->get($cachekey);
			if (!is_null($data)) {
				return $data;
			}
		}

		$data = self::createActivityFromItem($item_id, $object_mode, false, $announce_activity);

		DI::cache()->set($cachekey, $data, Duration::QUARTER_HOUR);
		return $data;
	}

	/**
	 * Creates an activity array for a given item id
	 *
	 * @param integer $item_id
	 * @param boolean $object_mode       true = Create the object, false = create the activity with the object
	 * @param boolean $api_mode          true = used for the API
	 * @param boolean $announce_activity true = the announced object is the activity, false = we announce the object link
	 * @return false|array
	 * @throws \Exception
	 */
	public static function createActivityFromItem(int $item_id, bool $object_mode = false, $api_mode = false, $announce_activity = false)
	{
		$condition = ['id' => $item_id];
		if (!$api_mode) {
			$condition['parent-network'] = Protocol::NATIVE_SUPPORT;
		}
		DI::logger()->info('Fetching activity', $condition);
		$item = Post::selectFirst(Item::DELIVER_FIELDLIST, $condition);
		if (!DBA::isResult($item)) {
			return false;
		}
		return self::createActivityFromArray($item, $object_mode, $api_mode, $announce_activity);
	}

	/**
	 * Creates an activity array for a given URI-Id and uid
	 *
	 * @param boolean $object_mode       true = Create the object, false = create the activity with the object
	 * @param boolean $api_mode          true = used for the API
	 * @param boolean $announce_activity true = the announced object is the activity, false = we announce the object link
	 * @return false|array
	 * @throws \Exception
	 */
	public static function createActivityFromUriId(int $uri_id, int $uid, bool $object_mode = false, $api_mode = false, $announce_activity = false)
	{
		$condition = ['uri-id' => $uri_id, 'uid' => [0, $uid]];
		if (!$api_mode) {
			$condition['parent-network'] = Protocol::NATIVE_SUPPORT;
		}
		DI::logger()->info('Fetching activity', $condition);
		$item = Post::selectFirst(Item::DELIVER_FIELDLIST, $condition, ['order' => ['uid' => true]]);
		if (!DBA::isResult($item)) {
			return false;
		}

		return self::createActivityFromArray($item, $object_mode, $api_mode, $announce_activity);
	}

	/**
	 * Creates an activity array for a given item id
	 *
	 * @param boolean $object_mode       true = Create the object, false = create the activity with the object
	 * @param boolean $api_mode          true = used for the API
	 * @param boolean $announce_activity true = the announced object is the activity, false = we announce the object link
	 * @return false|array
	 * @throws \Exception
	 */
	private static function createActivityFromArray(array $item, bool $object_mode = false, $api_mode = false, $announce_activity = false)
	{
		if (!$api_mode && !$item['deleted'] && $item['network'] == Protocol::ACTIVITYPUB) {
			$data = Post\Activity::getByURIId($item['uri-id']);
			if (!$item['origin'] && !empty($data)) {
				if (!$object_mode) {
					DI::logger()->info('Return stored conversation', ['item' => $item['id']]);
					return $data;
				} elseif (!empty($data['object'])) {
					DI::logger()->info('Return stored conversation object', ['item' => $item['id']]);
					return $data['object'];
				}
			}
		}

		if (!$api_mode && !$item['deleted'] && !$item['origin']) {
			DI::logger()->debug('Post is not ours and is not stored', ['id' => $item['id'], 'uri-id' => $item['uri-id']]);
			return false;
		}

		$type = self::getTypeOfItem($item);

		if (!$object_mode) {
			$data = ['@context' => ActivityPub::CONTEXT];

			if ($item['deleted'] && ($item['gravity'] == Item::GRAVITY_ACTIVITY)) {
				$type = 'Undo';
			} elseif ($item['deleted']) {
				$type = 'Delete';
			}
		} else {
			$data = [];
		}

		if ($type == 'Delete') {
			$data['id'] = DI::postUriGenerator()->newURI($item['guid']) . '/' . $type;
			;
		} elseif (($item['gravity'] == Item::GRAVITY_ACTIVITY) && ($type != 'Undo')) {
			$data['id'] = $item['uri'];
		} else {
			$data['id'] = $item['uri'] . '/' . $type;
		}

		$data['type'] = $type;

		if (($type != 'Announce') || ($item['gravity'] != Item::GRAVITY_PARENT)) {
			$link = $item['author-link'];
			$id   = $item['author-id'];
		} else {
			$link = $item['owner-link'];
			$id   = $item['owner-id'];
		}

		if ($api_mode) {
			$data['actor'] = self::getActorArrayByCid($id);
		} else {
			$data['actor'] = $link;
		}

		// @see https://github.com/friendica/friendica/issues/16150
		if (in_array($data['type'], ['Undo', 'Delete'])) {
			$data['published'] = DateTimeFormat::utc($item['edited'] . '+00:00', DateTimeFormat::ATOM);
		} else {
			$data['published'] = DateTimeFormat::utc($item['created'] . '+00:00', DateTimeFormat::ATOM);
		}

		$data['instrument'] = self::getService();

		$data = array_merge($data, self::createPermissionBlockForItem($item, false));

		if (in_array($data['type'], ['Create', 'Update', 'Delete'])) {
			$data['object'] = self::createNote($item, $api_mode);
		} elseif ($data['type'] == 'Add') {
			$data = self::createAddTag($item, $data);
		} elseif ($data['type'] == 'Announce') {
			if ($item['verb'] == ACTIVITY::ANNOUNCE) {
				if ($announce_activity) {
					$anounced_item  = Post::selectFirst(['uid'], ['uri-id' => $item['thr-parent-id'], 'origin' => true]);
					$data['object'] = self::createActivityFromUriId($item['thr-parent-id'], $anounced_item['uid'] ?? 0);
					unset($data['object']['@context']);
				} else {
					$data['object'] = $item['thr-parent'];
				}
			} else {
				$data = self::createAnnounce($item, $data, $api_mode);
			}
		} elseif ($data['type'] == 'Follow') {
			$data['object'] = $item['parent-uri'];
		} elseif ($data['type'] == 'Undo') {
			$data['object'] = self::createActivityFromItem($item['id'], true);
		} else {
			$data['diaspora:guid'] = $item['guid'];
			if (!empty($item['signed_text'])) {
				$data['diaspora:like'] = $item['signed_text'];
			}
			if (in_array($data['type'], ['Like', 'EmojiReact']) && EmojiReaction::isReaction((string) $item['body'])) {
				$data['content'] = $item['body'];
			}
			$data['object'] = $item['thr-parent'];
		}

		if (!empty($item['contact-uid'])) {
			$uid = $item['contact-uid'];
		} else {
			$uid = $item['uid'];
		}

		DI::logger()->info('Fetched activity', ['item' => $item['id'], 'uid' => $uid]);

		// We only sign our own activities
		if (!$api_mode && !$object_mode && $item['origin']) {
			$owner = User::getOwnerDataById($uid);
			return LDSignature::sign($data, $owner);
		} else {
			return $data;
		}

		/// @todo Create "conversation" entry
	}

	/**
	 * Creates a location entry for a given item array
	 *
	 * @param array $item Item array
	 * @return array with location array
	 */
	private static function createLocation(array $item): array
	{
		$location = ['type' => 'Place'];

		if (!empty($item['location'])) {
			$location['name'] = $item['location'];
		}

		$coord = [];

		if (empty($item['coord'])) {
			$coord = Map::getCoordinates($item['location']);
		} else {
			$coords = explode(' ', (string) $item['coord']);
			if (count($coords) == 2) {
				$coord = ['lat' => $coords[0], 'lon' => $coords[1]];
			}
		}

		if (!empty($coord['lat']) && !empty($coord['lon'])) {
			$location['latitude']  = $coord['lat'];
			$location['longitude'] = $coord['lon'];
		}

		return $location;
	}

	/**
	 * Appends emoji tags to a tag array according to the tags used.
	 *
	 * @param array $tags Tag array
	 * @param string $text Text containing tags like :tag:
	 * @return string|null normalized text or null
	 */
	private static function addEmojiTags(array &$tags, string $text): ?string
	{
		$emojis = Smilies::extractUsedSmilies($text, $normalized);
		foreach ($emojis as $name => $url) {
			$tags[] = [
				'type' => 'Emoji',
				'name' => $name,
				'icon' => [
					'type' => 'Image',
					'url'  => $url,
				],
			];
		}
		return $normalized;
	}

	/**
	 * Returns a tag array for a given item array
	 *
	 * @param array  $item      Item array
	 * @param string $quote_url Url of the attached quote link
	 * @return array of tags
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function createTagList(array $item, string $quote_url): array
	{
		$tags = [];

		$terms = Tag::getByURIId($item['uri-id'], [Tag::HASHTAG, Tag::MENTION, Tag::IMPLICIT_MENTION, Tag::EXCLUSIVE_MENTION]);
		foreach ($terms as $term) {
			if ($term['type'] == Tag::HASHTAG) {
				$url    = DI::baseUrl() . '/search?tag=' . urlencode((string) $term['name']);
				$tags[] = ['type' => 'Hashtag', 'href' => $url, 'name' => '#' . $term['name']];
			} else {
				$contact = Contact::getByURL($term['url'], false, ['addr']);
				if (empty($contact)) {
					continue;
				}
				if (!empty($contact['addr'])) {
					$mention = '@' . $contact['addr'];
				} else {
					$mention = '@' . $term['url'];
				}

				$tags[] = ['type' => 'Mention', 'href' => $term['url'], 'name' => $mention];
			}
		}

		$announce = self::getAnnounceArray($item);
		// Mention the original author upon commented reshares
		if (!empty($announce['comment'])) {
			$tags[] = ['type' => 'Mention', 'href' => $announce['actor']['url'], 'name' => '@' . $announce['actor']['addr']];
		}

		// @see https://codeberg.org/fediverse/fep/src/branch/main/fep/e232/fep-e232.md
		if (!empty($quote_url)) {
			$tags[] = [
				'type'      => 'Link',
				'mediaType' => 'application/ld+json; profile="https://www.w3.org/ns/activitystreams"',
				'href'      => $quote_url,
				'name'      => 'RE: ' . $quote_url,
			];
		}

		return $tags;
	}

	/**
	 * Adds attachment data to the JSON document
	 *
	 * @param array  $item Data of the item that is to be posted
	 *
	 * @return array with attachment data
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function createAttachmentList(array $item): array
	{
		$attachments = [];

		$urls = [];
		foreach (Post\Media::getByURIId($item['uri-id'], [PostMedia::TYPE_AUDIO, PostMedia::TYPE_IMAGE, PostMedia::TYPE_VIDEO, PostMedia::TYPE_DOCUMENT, PostMedia::TYPE_TORRENT, PostMedia::TYPE_HTML]) as $attachment) {
			if (in_array($attachment['url'], $urls)) {
				continue;
			}
			$urls[] = $attachment['url'];

			if ($attachment['type'] == PostMedia::TYPE_HTML) {
				$attach = [
					'type'    => 'Link',
					'href'    => $attachment['url'],
					'name'    => $attachment['name'],
					'content' => $attachment['description'],
				];
			} else {
				$attach = [
					'type' => 'Document',
					'url'  => $attachment['url'],
					'name' => $attachment['description'],
				];
			}

			$attach['mediaType'] = $attachment['mimetype'];

			if (!empty($attachment['height'])) {
				$attach['height'] = $attachment['height'];
			}

			if (!empty($attachment['width'])) {
				$attach['width'] = $attachment['width'];
			}

			if (!empty($attachment['preview'])) {
				$attach['image'] = $attachment['preview'];
			}

			$attachments[] = $attach;
		}

		return $attachments;
	}

	/**
	 * Remove image elements since they are added as attachment
	 *
	 * @param string $body HTML code
	 * @return string with removed images
	 */
	private static function removePictures(string $body): string
	{
		return BBCode::performWithEscapedTags($body, ['code', 'noparse', 'nobb', 'pre'], function ($text) {
			// Simplify image codes
			$text = preg_replace("/\[img\=([0-9]*)x([0-9]*)\](.*?)\[\/img\]/ism", '[img]$3[/img]', $text);
			$text = preg_replace("/\[img\=(.*?)\](.*?)\[\/img\]/ism", '[img]$1[/img]', $text);

			// Now remove local links
			$text = preg_replace_callback(
				'/\[url=([^\[\]]*)\]\[img\](.*)\[\/img\]\[\/url\]/Usi',
				function ($match) {
					// We remove the link when it is a link to a local photo page
					if (Photo::isLocalPage($match[1])) {
						return '';
					}
					// otherwise we just return the link
					return '[url]' . $match[1] . '[/url]';
				},
				$text,
			);

			// Remove all pictures
			return preg_replace("/\[img\]([^\[\]]*)\[\/img\]/Usi", '', $text);
		});
	}

	/**
	 * Creates event data
	 *
	 * @param array $item Item array
	 * @return array with the event data
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	private static function createEvent(array $item): array
	{
		$event              = [];
		$event['name']      = $item['event-summary'];
		$event['content']   = BBCode::convertForUriId($item['uri-id'], $item['event-desc'], BBCode::ACTIVITYPUB);
		$event['startTime'] = DateTimeFormat::utc($item['event-start'], 'c');

		// Only the timezone of local users is known
		if ($item['origin']) {
			$event['timezone'] = self::getEventTimezone($item);
		}

		if (!$item['event-nofinish']) {
			$event['endTime'] = DateTimeFormat::utc($item['event-finish'], 'c');
		}

		if (!empty($item['event-location'])) {
			$item['location']  = $item['event-location'];
			$event['location'] = self::createLocation($item);
		}

		// 2021.12: Backward compatibility value, all the events now "adjust" to the viewer timezone
		$event['dfrn:adjust'] = true;

		return $event;
	}

	/**
	 * Creates the summary of an event with its date and place
	 *
	 * Mastodon displays only the name, the summary and the link of an event.
	 *
	 * @param array $item Item array
	 * @return string plain text summary
	 */
	private static function createEventSummary(array $item): string
	{
		$user  = User::getById((int) $item['uid'], ['language']);
		$start = new DateTime($item['event-start'], new DateTimeZone('UTC'));
		$start->setTimezone(new DateTimeZone(self::getEventTimezone($item)));

		$date     = DI::l10n()->formatDateTimeBySkeleton($start, 'yMMMMEEEEdjmz', ($user['language'] ?? '') ?: DI::config()->get('system', 'language'));
		$location = trim((string) preg_replace('/\s+/u', ' ', BBCode::toPlaintext((string) $item['event-location'], false)));

		return implode(' - ', array_filter([$date, $location], fn (string $part): bool => $part !== ''));
	}

	/**
	 * Fetches the timezone in which the owner created the event
	 *
	 * @param array $item Item array
	 * @return string IANA timezone identifier
	 */
	private static function getEventTimezone(array $item): string
	{
		$user     = User::getById((int) $item['uid'], ['timezone']);
		$timezone = ($user['timezone'] ?? '') ?: DI::config()->get('system', 'default_timezone', 'UTC');

		return in_array($timezone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) ? $timezone : 'UTC';
	}

	/**
	 * Creates the question specific fields of a poll
	 *
	 * @param integer $uri_id
	 * @return array
	 * @throws \Exception
	 */
	private static function createQuestion(int $uri_id): array
	{
		$question = Post\Question::getByURIId($uri_id);
		if (empty($question)) {
			return [];
		}

		$closed = ($question['end-time'] > DBA::NULL_DATETIME) && ($question['end-time'] <= DateTimeFormat::utcNow());
		$hidden = $question['hide-totals'] && !$closed;

		$options = [];
		foreach (Post\QuestionOption::getByURIId($uri_id) as $option) {
			$options[] = [
				'type'    => 'Note',
				'name'    => $option['name'],
				'replies' => ['type' => 'Collection', 'totalItems' => $hidden ? 0 : (int) $option['replies']],
			];
		}

		$data = [
			($question['multiple'] ? 'anyOf' : 'oneOf') => $options,
			'votersCount'                               => (int) $question['voters'],
		];

		if ($question['end-time'] > DBA::NULL_DATETIME) {
			$data['endTime'] = DateTimeFormat::utc($question['end-time'] . '+00:00', DateTimeFormat::ATOM);
			if ($closed) {
				$data['closed'] = $data['endTime'];
			}
		}

		return $data;
	}

	/**
	 * Creates a note/article object array
	 *
	 * @param array $item
	 * @param bool  $api_mode
	 * @return array with the object data
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function createNote(array $item, bool $api_mode = false): array
	{
		if (empty($item)) {
			return [];
		}

		// We are treating posts differently when they are directed to a community.
		// This is done to better support Lemmy. Most of the changes should work with other systems as well.
		// But to not risk compatibility issues we currently perform the changes only for communities.
		if ($item['gravity'] == Item::GRAVITY_PARENT) {
			$isCommunityPost = !empty(Tag::getByURIId($item['uri-id'], [Tag::EXCLUSIVE_MENTION]));
			$links           = Post\Media::getByURIId($item['uri-id'], [PostMedia::TYPE_HTML]);
			if ($isCommunityPost && (count($links) == 1)) {
				$link = $links[0]['url'];
			}
		} else {
			$isCommunityPost = false;
		}

		$title   = $item['title'];
		$summary = $item['content-warning'] ?: BBCode::toPlaintext(BBCode::getAbstract($item['body'], Protocol::ACTIVITYPUB));
		$type    = '';

		if ($item['event-type'] == 'event') {
			$type = 'Event';
		} elseif (!empty($title)) {
			if (!$isCommunityPost || empty($link)) {
				switch (DI::pConfig()->get($item['uid'], 'system', 'article_mode') ?? ActivityPub::ARTICLE_DEFAULT) {
					case ActivityPub::ARTICLE_DEFAULT:
						$type = 'Article';
						break;
					case ActivityPub::ARTICLE_USE_SUMMARY:
						$type = 'Note';
						if (!$summary) {
							$summary = $title;
						} else {
							$item['raw-body'] = '[h4][b]' . $title . "[/b][/h4]\n\n" . $item['raw-body'];
							$item['body']     = '[h4][b]' . $title . "[/b][/h4]\n\n" . $item['body'];
						}
						$title = '';
						break;
					case ActivityPub::ARTICLE_EMBED_TITLE:
						$type             = 'Note';
						$item['raw-body'] = '[b]' . $title . "[/b]\n\n" . $item['raw-body'];
						$item['body']     = '[b]' . $title . "[/b]\n\n" . $item['body'];
						$title            = '';
						break;
				}
			} else {
				// "Page" is used by Lemmy for posts that contain an external link
				$type = 'Page';
			}
		} else {
			$type = 'Note';
		}

		if (($type != 'Event') && (($item['post-type'] ?? 0) == Item::PT_POLL) && Post\Question::getByURIId($item['uri-id'], ['id'])) {
			$type = 'Question';
		}

		if ($item['deleted']) {
			$type = 'Tombstone';
		}

		$data         = [];
		$data['id']   = $item['uri'];
		$data['type'] = $type;

		if ($item['deleted']) {
			return $data;
		}

		if ($item['uri'] != $item['thr-parent']) {
			$data['inReplyTo'] = $item['thr-parent'];
		} else {
			$data['inReplyTo'] = null;
		}

		$data['diaspora:guid'] = $item['guid'];
		$data['published']     = DateTimeFormat::utc($item['created'] . '+00:00', DateTimeFormat::ATOM);

		if ($item['created'] != $item['edited']) {
			$data['updated'] = DateTimeFormat::utc($item['edited'] . '+00:00', DateTimeFormat::ATOM);
		}

		$data['url'] = $item['plink'];
		if ($api_mode) {
			$data['attributedTo'] = self::getActorArrayByCid($item['author-id']);
		} else {
			$data['attributedTo'] = $item['author-link'];
		}
		$data['sensitive'] = (bool) $item['sensitive'];

		if (!empty($item['context']) && ($item['context'] != './')) {
			$data['context'] = $item['context'];
		}

		if (!empty($item['conversation']) && ($item['conversation'] != './')) {
			$data['conversation'] = $item['conversation'];
		}

		if (!empty($title)) {
			$data['name'] = BBCode::toPlaintext($title, false);
		}

		if ($type === 'Event' && $item['origin'] && empty($summary)) {
			$summary = self::createEventSummary($item);
		}

		if (!empty($summary)) {
			$data['summary'] = $summary;
		}

		$permission_block = self::getReceiversForUriId($item['uri-id'], false);

		$real_quote = false;

		$item = Post\Media::addHTMLAttachmentToItem($item);

		$body   = $item['body'];
		$emojis = [];
		if (in_array($type, ['Note', 'Question'])) {
			$body = $item['raw-body'] ?? self::removePictures($body);
		}
		$body = self::addEmojiTags($emojis, $body);

		// In group threads the mentions are only transmitted as tags, not as text (this is how Lemmy works)
		if ((empty($item['uid']) || !Feature::isEnabled($item['uid'], Feature::EXPLICIT_MENTIONS)) && !Post\Group::isGroupPost($item['thr-parent-id'])) {
			$body = self::prependMentions($body, $item['uri-id'], $item['author-link']);
		}

		if ($type == 'Event') {
			$data = array_merge($data, self::createEvent($item));
		} else {
			if ($isCommunityPost) {
				// For community posts we remove the visible "!user@domain.tld".
				// This improves the look at systems like Lemmy.
				// Also in the future we should control the community delivery via other methods.
				$body = preg_replace("/!\[url\=[^\[\]]*\][^\[\]]*\[\/url\]/ism", '', (string) $body);
			}

			if ($type == 'Page') {
				// When we transmit "Page" posts we have to remove the attachment.
				// The attachment contains the link that we already transmit in the "url" field.
				$body = BBCode::removeAttachment($body);
			}

			$body = BBCode::setMentionsToNicknames($body);

			if (!empty($item['quote-uri-id']) && ($item['quote-uri-id'] != $item['uri-id'])) {
				if (Post::exists(['uri-id' => $item['quote-uri-id'], 'network' => [Protocol::ACTIVITYPUB, Protocol::DFRN]])) {
					$real_quote = true;
					// Currently deactivated until we now the format, see https://github.com/friendica/friendica/issues/15688#issuecomment-4470527471
					// $data['_misskey_content'] = BBCode::convertForUriId($item['uri-id'], BBCode::removeSharedData($body), BBCode::ACTIVITYPUB);
					$data['quoteUrl'] = $item['quote-uri'];
					$data['quoteUri'] = $item['quote-uri'];
					$body             = DI::contentItem()->addShareLink($body, $item['quote-uri-id']);
				} else {
					$body = DI::contentItem()->addSharedPost($item, $body);
				}
			}

			$data['content'] = BBCode::convertForUriId($item['uri-id'], $body, BBCode::ACTIVITYPUB);

			if ($type == 'Question') {
				$data = array_merge($data, self::createQuestion($item['uri-id']));
			}
		}

		// The regular "content" field does contain a minimized HTML. This is done since systems like
		// Mastodon has got problems with - for example - embedded pictures.
		// The contentMap does contain the unmodified HTML.
		$language = self::getLanguage($item);
		if (!empty($language)) {
			$richbody = BBCode::setMentionsToNicknames($item['body'] ?? '');
			$richbody = Post\Media::removeFromEndOfBody($richbody);
			if (!empty($item['quote-uri-id']) && ($item['quote-uri-id'] != $item['uri-id'])) {
				if ($real_quote) {
					$richbody = DI::contentItem()->addShareLink($richbody, $item['quote-uri-id']);
				} else {
					$richbody = DI::contentItem()->addSharedPost($item, $richbody);
				}
			}
			$richbody = BBCode::replaceAttachment($richbody);

			$data['contentMap'][$language] = BBCode::convertForUriId($item['uri-id'], $richbody, BBCode::EXTERNAL);

			if ($data['content'] == '') {
				$data['content'] = $data['contentMap'][$language];
			}
		}

		if (!empty($item['quote-uri-id']) && ($item['quote-uri-id'] != $item['uri-id'])) {
			$source = DI::contentItem()->addSharedPost($item, $item['body']);
		} else {
			$source = $item['body'];
		}

		$data['source'] = ['content' => $source, 'mediaType' => "text/bbcode"];

		if (!empty($item['signed_text']) && ($item['uri'] != $item['thr-parent'])) {
			$data['diaspora:comment'] = $item['signed_text'];
		}

		// @todo full support of GoToSocial's interaction policy
		// @see https://docs.gotosocial.org/en/latest/federation/interaction_policy/
		if ($item['private'] != Item::PRIVATE) {
			$data['interactionPolicy'] = [
				'canQuote' => [
					'automaticApproval' => [ActivityPub::PUBLIC_COLLECTION],
				],
			];
		}

		$data['attachment'] = self::createAttachmentList($item);
		$data['tag']        = array_merge(self::createTagList($item, $data['quoteUrl'] ?? ''), $emojis);

		$data['replies'] = [
			'id'         => $item['uri'] . '/replies',
			'type'       => 'Collection',
			'totalItems' => Post::countPosts(['thr-parent-id' => $item['uri-id'], 'gravity' => Item::GRAVITY_COMMENT, 'deleted' => false, 'private' => [Item::PUBLIC, Item::UNLISTED]]),
		];

		$data['emojiReactions'] = $item['uri'] . '/reactions';

		if (empty($data['location']) && (!empty($item['coord']) || !empty($item['location']))) {
			$data['location'] = self::createLocation($item);
		}

		if (!empty($item['app'])) {
			$data['generator'] = ['type' => 'Application', 'name' => $item['app']];
		}

		$data = array_merge($data, $permission_block);

		return $data;
	}

	/**
	 * Fetches the language from the post, the user or the system.
	 *
	 * @param array $item
	 * @return string language string
	 */
	private static function getLanguage(array $item): string
	{
		// Try to fetch the language from the post itself
		if (!empty($item['language'])) {
			$languages = array_keys(json_decode((string) $item['language'], true));
			if (!empty($languages[0])) {
				return DI::l10n()->toISO6391($languages[0]);
			}
		}

		// Otherwise use the user's language
		if (!empty($item['uid'])) {
			$user = DBA::selectFirst('user', ['language'], ['uid' => $item['uid']]);
			if (!empty($user['language'])) {
				return DI::l10n()->toISO6391($user['language']);
			}
		}

		// And finally just use the system language
		return DI::l10n()->toISO6391(DI::config()->get('system', 'language'));
	}

	/**
	 * Creates an an "add tag" entry
	 *
	 * @param array $item Item array
	 * @param array $activity activity data
	 * @return array with activity data for adding tags
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function createAddTag(array $item, array $activity): array
	{
		$object = XML::parseString($item['object']);
		$target = XML::parseString($item['target']);

		$activity['diaspora:guid'] = $item['guid'];
		$activity['actor']         = $item['author-link'];
		$activity['target']        = (string) $target->id;
		$activity['summary']       = BBCode::toPlaintext($item['body']);
		$activity['object']        = ['id' => (string) $object->id, 'type' => 'tag', 'name' => (string) $object->title, 'content' => (string) $object->content];

		return $activity;
	}

	/**
	 * Creates an announce object entry
	 *
	 * @param array $item Item array
	 * @param array $activity activity data
	 * @param bool  $api_mode
	 * @return array with activity data
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function createAnnounce(array $item, array $activity, bool $api_mode = false): array
	{
		$orig_body = $item['body'];
		$announce  = self::getAnnounceArray($item);
		if (empty($announce)) {
			$activity['type']   = 'Create';
			$activity['object'] = self::createNote($item, $api_mode);
			return $activity;
		}

		if (empty($announce['comment'])) {
			// Pure announce, without a quote
			$activity['type']   = 'Announce';
			$activity['object'] = $announce['object']['uri'];
			return $activity;
		}

		// Quote
		$activity['type']   = 'Create';
		$item['body']       = $announce['comment'] . "\n" . $announce['object']['plink'];
		$activity['object'] = self::createNote($item, $api_mode);

		/// @todo Finally decide how to implement this in AP. This is a possible way:
		$activity['object']['attachment'][] = self::createNote($announce['object']);

		$activity['object']['source']['content'] = $orig_body;
		return $activity;
	}

	/**
	 * Return announce related data if the item is an announce
	 *
	 * @param array $item
	 * @return array Announcement array
	 */
	private static function getAnnounceArray(array $item): array
	{
		$reshared = DI::contentItem()->getSharedPost($item, Item::DELIVER_FIELDLIST);
		if (empty($reshared)) {
			return [];
		}

		if (!in_array($reshared['post']['network'], [Protocol::ACTIVITYPUB, Protocol::DFRN])) {
			return [];
		}

		$profile = APContact::getByURL($reshared['post']['author-link'], false);
		if (empty($profile)) {
			return [];
		}

		return ['object' => $reshared['post'], 'actor' => $profile, 'comment' => $reshared['comment']];
	}

	/**
	 * Checks if the provided item array is an announce
	 *
	 * @param array $item Item array
	 * @return boolean Whether item is an announcement
	 */
	public static function isAnnounce(array $item): bool
	{
		if (!empty($item['verb']) && ($item['verb'] == Activity::ANNOUNCE)) {
			return true;
		}

		$announce = self::getAnnounceArray($item);
		if (empty($announce)) {
			return false;
		}

		return empty($announce['comment']);
	}

	/**
	 * Creates an activity id for a given contact id
	 *
	 * @param integer $cid Contact ID of target
	 * @param integer $uid Optional user id. if empty, the contact uid is used.
	 *
	 * @return bool|string activity id
	 */
	public static function activityIDFromContact(int $cid, int $uid = 0)
	{
		$contact = DBA::selectFirst('contact', ['uid', 'id', 'created'], ['id' => $cid]);
		if (!DBA::isResult($contact)) {
			return false;
		}

		$hash = hash('ripemd128', (string) $uid ?: $contact['uid'] . '-' . $contact['id'] . '-' . $contact['created']);
		$uuid = substr($hash, 0, 8) . '-' . substr($hash, 8, 4) . '-' . substr($hash, 12, 4) . '-' . substr($hash, 16, 4) . '-' . substr($hash, 20, 12);
		return DI::baseUrl() . '/activity/' . $uuid;
	}

	/**
	 * Transmits a contact suggestion to a given inbox
	 *
	 * @param array   $owner         Sender owner-view record
	 * @param string  $inbox         Target inbox
	 * @param integer $suggestion_id Suggestion ID
	 * @return boolean was the transmission successful?
	 * @throws \Exception
	 */
	public static function sendContactSuggestion(array $owner, string $inbox, int $suggestion_id): bool
	{
		$suggestion = DI::fsuggest()->selectOneById($suggestion_id);

		$data = [
			'@context'   => ActivityPub::CONTEXT,
			'id'         => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'       => 'Announce',
			'actor'      => $owner['url'],
			'object'     => $suggestion->url,
			'content'    => $suggestion->note,
			'instrument' => self::getService(),
			'to'         => [ActivityPub::PUBLIC_COLLECTION],
			'cc'         => [],
		];

		$signed = LDSignature::sign($data, $owner);

		DI::logger()->info('Deliver profile deletion for user ' . $owner['uid'] . ' to ' . $inbox . ' via ActivityPub');
		return HTTPSignature::transmit($signed, $inbox, $owner);
	}

	/**
	 * Transmits a profile relocation to a given inbox
	 *
	 * @param array  $owner Sender owner-view record
	 * @param string $inbox Target inbox
	 * @return boolean was the transmission successful?
	 * @throws \Exception
	 */
	public static function sendProfileRelocation(array $owner, string $inbox): bool
	{
		$data = [
			'@context'   => ActivityPub::CONTEXT,
			'id'         => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'       => 'dfrn:relocate',
			'actor'      => $owner['url'],
			'object'     => $owner['url'],
			'published'  => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
			'instrument' => self::getService(),
			'to'         => [ActivityPub::PUBLIC_COLLECTION],
			'cc'         => [],
		];

		$signed = LDSignature::sign($data, $owner);

		DI::logger()->info('Deliver profile relocation for user ' . $owner['uid'] . ' to ' . $inbox . ' via ActivityPub');
		return HTTPSignature::transmit($signed, $inbox, $owner);
	}

	/**
	 * Transmits a profile deletion to a given inbox
	 *
	 * @param array  $owner Sender owner-view record
	 * @param string $inbox Target inbox
	 * @return boolean was the transmission successful?
	 * @throws \Exception
	 */
	public static function sendProfileDeletion(array $owner, string $inbox): bool
	{
		if (empty($owner['uprvkey'])) {
			DI::logger()->error('No private key for owner found, the deletion message cannot be processed.', ['user' => $owner['uid']]);
			return false;
		}

		$data = [
			'@context'   => ActivityPub::CONTEXT,
			'id'         => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'       => 'Delete',
			'actor'      => $owner['url'],
			'object'     => $owner['url'],
			'published'  => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
			'instrument' => self::getService(),
			'to'         => [ActivityPub::PUBLIC_COLLECTION],
			'cc'         => [],
		];

		$signed = LDSignature::sign($data, $owner);

		DI::logger()->info('Deliver profile deletion for user ' . $owner['uid'] . ' to ' . $inbox . ' via ActivityPub');
		return HTTPSignature::transmit($signed, $inbox, $owner);
	}

	/**
	 * Transmits a profile change to a given inbox
	 *
	 * @param array  $owner Sender owner-view record
	 * @param string $inbox Target inbox
	 * @return boolean was the transmission successful?
	 * @throws HTTPException\InternalServerErrorException
	 * @throws HTTPException\NotFoundException
	 * @throws \ImagickException
	 */
	public static function sendProfileUpdate(array $owner, string $inbox): bool
	{
		$profile = APContact::getByURL($owner['url']);

		$data = [
			'@context'   => ActivityPub::CONTEXT,
			'id'         => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'       => 'Update',
			'actor'      => $owner['url'],
			'object'     => self::getProfile($owner['uid']),
			'published'  => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
			'instrument' => self::getService(),
			'to'         => [$profile['followers']],
			'cc'         => [],
		];

		$signed = LDSignature::sign($data, $owner);

		DI::logger()->info('Deliver profile update for user ' . $owner['uid'] . ' to ' . $inbox . ' via ActivityPub');
		return HTTPSignature::transmit($signed, $inbox, $owner);
	}

	/**
	 * Transmits a given activity to a target
	 *
	 * @param string  $activity Type name
	 * @param string  $target   Target profile
	 * @param integer $uid      User ID
	 * @param string  $id Activity-identifier
	 * @return bool
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 * @throws \Exception
	 */
	public static function sendActivity(string $activity, string $target, int $uid, string $id = ''): bool
	{
		$profile = APContact::getByURL($target);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for target', ['target' => $target, 'profile' => $profile]);
			return false;
		}

		$owner = User::getOwnerDataById($uid);
		if (empty($owner)) {
			DI::logger()->warning('No user found for actor, aborting', ['uid' => $uid]);
			return false;
		}

		if (empty($id)) {
			$id = DI::baseUrl() . '/activity/' . System::createGUID();
		}

		$data = [
			'@context'   => ActivityPub::CONTEXT,
			'id'         => $id,
			'type'       => $activity,
			'actor'      => $owner['url'],
			'object'     => $profile['url'],
			'instrument' => self::getService(),
			'to'         => [$profile['url']],
		];

		DI::logger()->info('Sending activity ' . $activity . ' to ' . $target . ' for user ' . $uid);

		$signed = LDSignature::sign($data, $owner);
		return HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Creates a vote for a question option. Votes are notes without content that contain the name of the option.
	 *
	 * @param string $pollUri     The poll's own ActivityPub uri
	 * @param string $pollAuthor  The poll author's actor url
	 * @param string $optionName  The exact text of the chosen option
	 * @param string $voterActor  The voting user's actor url
	 * @return array
	 */
	public static function createQuestionVote(string $pollUri, string $pollAuthor, string $optionName, string $voterActor): array
	{
		return [
			'@context' => ActivityPub::CONTEXT,
			'id'       => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'     => 'Create',
			'actor'    => $voterActor,
			'to'       => [$pollAuthor],
			'object'   => [
				'id'           => DI::baseUrl() . '/activity/' . System::createGUID(),
				'type'         => 'Note',
				'attributedTo' => $voterActor,
				'to'           => [$pollAuthor],
				'inReplyTo'    => $pollUri,
				'name'         => $optionName,
			],
			'instrument' => self::getService(),
		];
	}

	/**
	 * Transmits a vote for a poll option to the poll's author.
	 *
	 * @param string  $pollUri    The poll's own ActivityPub uri
	 * @param string  $pollAuthor The poll author's actor url
	 * @param string  $optionName The exact text of the chosen option
	 * @param integer $uid        The voting user's id
	 * @return bool
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function sendQuestionVote(string $pollUri, string $pollAuthor, string $optionName, int $uid): bool
	{
		$profile = APContact::getByURL($pollAuthor);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for poll author', ['author' => $pollAuthor]);
			return false;
		}

		$owner = User::getOwnerDataById($uid);
		if (empty($owner)) {
			DI::logger()->warning('No user found for actor, aborting', ['uid' => $uid]);
			return false;
		}

		$data = self::createQuestionVote($pollUri, $profile['url'], $optionName, $owner['url']);

		DI::logger()->info('Sending poll vote', ['option' => $optionName, 'poll' => $pollUri, 'uid' => $uid]);

		$signed = LDSignature::sign($data, $owner);
		return HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Forwards a moderation report to the remote server of the reported account via ActivityPub Flag.
	 *
	 * @param int $reportId Moderation report id
	 * @return bool success
	 * @throws HTTPException\InternalServerErrorException
	 * @throws \Exception
	 */
	public static function sendModerationReport(int $reportId): bool
	{
		try {
			$report = DI::report()->selectOneById($reportId);
		} catch (\Throwable $e) {
			DI::logger()->notice('Cannot forward report, report not found', ['report_id' => $reportId, 'exception' => $e]);
			return false;
		}

		if (!$report->forward) {
			DI::logger()->debug('Skipping report forwarding, forwarding disabled', ['report_id' => $reportId]);
			return false;
		}

		if (empty($report->reporterUid)) {
			DI::logger()->debug('Skipping report forwarding, no local reporter user', ['report_id' => $reportId]);
			return false;
		}

		$target = Contact::getById($report->cid, ['url', 'addr']);
		if (empty($target['url']) || DI::baseUrl()->isLocalUrl($target['url'])) {
			DI::logger()->debug('Skipping report forwarding, target is local or missing URL', ['report_id' => $reportId, 'target' => $target]);
			return false;
		}

		$profile = APContact::getByURL($target['url']);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('Skipping report forwarding, no remote inbox found', ['report_id' => $reportId, 'target_url' => $target['url']]);
			return false;
		}

		$owner = User::getOwnerDataById((int) $report->reporterUid);
		if (empty($owner['url'])) {
			DI::logger()->warning('Skipping report forwarding, owner data not found', ['report_id' => $reportId, 'uid' => $report->reporterUid]);
			return false;
		}

		$objects = [['id' => $target['url']]];
		foreach ($report->posts as $post) {
			$postRow = Post::selectFirst(['uri'], ['uri-id' => $post->uriId]);
			if (!empty($postRow['uri'])) {
				$objects[] = ['id' => $postRow['uri']];
			}
		}

		$data = [
			'@context'   => ActivityPub::CONTEXT,
			'id'         => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'       => 'Flag',
			'actor'      => $owner['url'],
			'object'     => $objects,
			'content'    => $report->comment,
			'published'  => DateTimeFormat::utcNow(DateTimeFormat::ATOM),
			'instrument' => self::getService(),
			'to'         => [$profile['url'] ?? $target['url']],
		];

		DI::logger()->info('Sending moderation report via ActivityPub', ['report_id' => $reportId, 'target' => $target['url'], 'inbox' => $profile['inbox']]);

		$signed  = LDSignature::sign($data, $owner);
		$success = HTTPSignature::transmit($signed, $profile['inbox'], $owner);

		if ($success) {
			DI::logger()->info('Forwarded moderation report to remote server', ['report_id' => $reportId, 'target' => $target['url'], 'inbox' => $profile['inbox']]);
		} else {
			DI::logger()->warning('Failed forwarding moderation report to remote server', ['report_id' => $reportId, 'target' => $target['url'], 'inbox' => $profile['inbox']]);
		}

		return $success;
	}

	/**
	 * Transmits a "follow object" activity to a target
	 * This is a preparation for sending automated "follow" requests when receiving "Announce" messages
	 *
	 * @param string  $object Object URL
	 * @param string  $target Target profile
	 * @param integer $uid    User ID
	 * @return bool
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 * @throws \Exception
	 */
	public static function sendFollowObject(string $object, string $target, int $uid = 0): bool
	{
		$profile = APContact::getByURL($target);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for target', ['target' => $target, 'profile' => $profile]);
			return false;
		}

		if (empty($uid)) {
			// We need to use some user as a sender. It doesn't care who it will send. We will use an administrator account.
			$admin = User::getFirstAdmin(['uid']);
			if (!$admin) {
				DI::logger()->warning('No available admin user for transmission', ['target' => $target]);
				return false;
			}

			$uid = $admin['uid'];
		}

		$condition = [
			'verb'      => Activity::FOLLOW, 'uid' => 0, 'parent-uri' => $object,
			'author-id' => Contact::getPublicIdByUserId($uid),
		];
		if (Post::exists($condition)) {
			DI::logger()->info('Follow for ' . $object . ' for user ' . $uid . ' does already exist.');
			return false;
		}

		$owner = User::getOwnerDataById($uid);

		$data = [
			'@context'   => ActivityPub::CONTEXT,
			'id'         => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'       => 'Follow',
			'actor'      => $owner['url'],
			'object'     => $object,
			'instrument' => self::getService(),
			'to'         => [$profile['url']],
		];

		DI::logger()->info('Sending follow ' . $object . ' to ' . $target . ' for user ' . $uid);

		$signed = LDSignature::sign($data, $owner);
		return HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Transmit a message that the contact request had been accepted
	 *
	 * @param string  $target Target profile
	 * @param string  $id Object id
	 * @param integer $uid    User ID
	 * @return void
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function sendContactAccept(string $target, string $id, int $uid)
	{
		$profile = APContact::getByURL($target);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for target', ['target' => $target, 'profile' => $profile]);
			return;
		}

		$owner = User::getOwnerDataById($uid);
		if (!$owner) {
			DI::logger()->notice('No user found for actor', ['uid' => $uid]);
			return;
		}

		$data = [
			'@context' => ActivityPub::CONTEXT,
			'id'       => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'     => 'Accept',
			'actor'    => $owner['url'],
			'object'   => [
				'id'     => $id,
				'type'   => 'Follow',
				'actor'  => $profile['url'],
				'object' => $owner['url'],
			],
			'instrument' => self::getService(),
			'to'         => [$profile['url']],
		];

		DI::logger()->debug('Sending accept to ' . $target . ' for user ' . $uid . ' with id ' . $id);

		$signed = LDSignature::sign($data, $owner);
		HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Reject a contact request or terminates the contact relation
	 *
	 * @param string $target   Target profile
	 * @param string $objectId Object id
	 * @param array  $owner    Sender owner-view record
	 * @return bool Operation success
	 * @throws HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function sendContactReject(string $target, string $objectId, array $owner): bool
	{
		$profile = APContact::getByURL($target);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for target', ['target' => $target, 'profile' => $profile]);
			return false;
		}

		$data = [
			'@context' => ActivityPub::CONTEXT,
			'id'       => DI::baseUrl() . '/activity/' . System::createGUID(),
			'type'     => 'Reject',
			'actor'    => $owner['url'],
			'object'   => [
				'id'     => $objectId,
				'type'   => 'Follow',
				'actor'  => $profile['url'],
				'object' => $owner['url'],
			],
			'instrument' => self::getService(),
			'to'         => [$profile['url']],
		];

		DI::logger()->debug('Sending reject to ' . $target . ' for user ' . $owner['uid'] . ' with id ' . $objectId);

		$signed = LDSignature::sign($data, $owner);
		return HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Transmits a message that we don't want to follow this contact anymore
	 *
	 * @param string  $target Target profile
	 * @param integer $cid    Contact id
	 * @param array   $owner  Sender owner-view record
	 * @return bool success
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 * @throws \Exception
	 */
	public static function sendContactUndo(string $target, int $cid, array $owner): bool
	{
		$profile = APContact::getByURL($target);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for target', ['target' => $target, 'profile' => $profile]);
			return false;
		}

		$object_id = self::activityIDFromContact($cid);
		if (empty($object_id)) {
			return false;
		}

		$objectId = DI::baseUrl() . '/activity/' . System::createGUID();

		$data = [
			'@context' => ActivityPub::CONTEXT,
			'id'       => $objectId,
			'type'     => 'Undo',
			'actor'    => $owner['url'],
			'object'   => [
				'id'     => $object_id,
				'type'   => 'Follow',
				'actor'  => $owner['url'],
				'object' => $profile['url'],
			],
			'instrument' => self::getService(),
			'to'         => [$profile['url']],
		];

		DI::logger()->info('Sending undo to ' . $target . ' for user ' . $owner['uid'] . ' with id ' . $objectId);

		$signed = LDSignature::sign($data, $owner);
		return HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Transmits a message that we don't want to block this contact anymore
	 *
	 * @param string  $target Target profile
	 * @param integer $cid    Contact id
	 * @param array   $owner  Sender owner-view record
	 * @return bool success
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 * @throws \Exception
	 */
	public static function sendContactUnblock(string $target, int $cid, array $owner): bool
	{
		$profile = APContact::getByURL($target);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for target', ['target' => $target, 'profile' => $profile]);
			return false;
		}

		$object_id = self::activityIDFromContact($cid, $owner['uid']);
		if (empty($object_id)) {
			return false;
		}

		$objectId = DI::baseUrl() . '/activity/' . System::createGUID();

		$data = [
			'@context' => ActivityPub::CONTEXT,
			'id'       => $objectId,
			'type'     => 'Undo',
			'actor'    => $owner['url'],
			'object'   => [
				'id'     => $object_id,
				'type'   => 'Block',
				'actor'  => $owner['url'],
				'object' => $profile['url'],
			],
			'instrument' => self::getService(),
			'to'         => [$profile['url']],
		];

		DI::logger()->info('Sending undo to ' . $target . ' for user ' . $owner['uid'] . ' with id ' . $objectId);

		$signed = LDSignature::sign($data, $owner);
		return HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Accepts a quote request
	 *
	 * @param string $remote_actor      Remote actor URL
	 * @param string $remote_quote_id   Remote quote ID
	 * @param string $remote_quote_guid Remote quote guid
	 * @param string $local_actor       Local actor URL
	 * @param string $local_quote_id    Local quote ID
	 * @param string $request_id        Quote request ID
	 * @param array  $owner             Sender owner-view record
	 * @return bool success
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 * @throws \Exception
	 */
	public static function acceptQuoteRequest(string $remote_actor, string $remote_quote_id, string $remote_quote_guid, string $local_actor, string $local_quote_id, string $request_id, array $owner): bool
	{
		$profile = APContact::getByURL($remote_actor);
		if (empty($profile['inbox'])) {
			DI::logger()->warning('No inbox found for target', ['target' => $remote_actor, 'profile' => $profile]);
			return false;
		}

		$objectId = DI::baseUrl() . '/activity/' . System::createGUID();

		$data = [
			'@context' => ActivityPub::CONTEXT,
			'type'     => 'Accept',
			'to'       => $remote_actor,
			'id'       => $objectId,
			'actor'    => $local_actor,
			'object'   => [
				'type'       => 'QuoteRequest',
				'id'         => $request_id,
				'actor'      => $remote_actor,
				'object'     => $local_quote_id,
				'instrument' => $remote_quote_id,
			],
			'result'     => $local_quote_id . '/quote_authorization/' . $remote_quote_guid,
			'instrument' => self::getService(),
		];

		DI::logger()->info('Accept quote request', ['id' => $request_id, 'quote-id' => $local_quote_id, 'remote-id' => $remote_quote_id, 'actor' => $remote_actor, 'data' => $data]);

		$signed = LDSignature::sign($data, $owner);
		return HTTPSignature::transmit($signed, $profile['inbox'], $owner);
	}

	/**
	 * Prepends mentions (@) to $body variable
	 *
	 * @param string $body HTML code
	 * @param string $authorLink Author link
	 * @return string HTML code with prepended mentions
	 */
	private static function prependMentions(string $body, int $uriId, string $authorLink): string
	{
		$mentions = [];

		foreach (Tag::getByURIId($uriId, [Tag::IMPLICIT_MENTION]) as $tag) {
			$profile = Contact::getByURL($tag['url'], false, ['addr', 'contact-type', 'nick']);
			if (
				!empty($profile['addr'])
				&& $profile['contact-type'] != Contact::TYPE_COMMUNITY
				&& !strstr($body, (string) $profile['addr'])
				&& !strstr($body, (string) $tag['url'])
				&& $tag['url'] !== $authorLink
			) {
				$mentions[] = '@[url=' . $tag['url'] . ']' . $profile['nick'] . '[/url]';
			}
		}

		$mentions[] = $body;

		return implode(' ', $mentions);
	}
}
