<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Domain\Contact;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Base\Event\ArrayFilterEvent;
use Friendica\Domain\User\User;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;
use Friendica\Delivery\Protocol\Diaspora;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

/**
 * Manage compatibility with federated networks
 */
class Protocol
{
	// Native support
	public const ACTIVITYPUB = 'apub';    // ActivityPub (Pleroma, Mastodon, Osada, ...)
	public const DFRN        = 'dfrn';    // Friendica, Mistpark, other DFRN implementations
	public const DIASPORA    = 'dspr';    // Diaspora, Hubzilla, Socialhome, Ganggo
	public const FEED        = 'feed';    // RSS/Atom feeds with no known "post/notify" protocol
	public const MAIL        = 'mail';    // IMAP/POP

	public const NATIVE_SUPPORT = [self::DFRN, self::DIASPORA, self::FEED, self::MAIL, self::ACTIVITYPUB];

	public const FEDERATED = [self::DFRN, self::DIASPORA, self::ACTIVITYPUB];

	public const SUPPORT_PRIVATE = [self::DFRN, self::DIASPORA, self::MAIL, self::ACTIVITYPUB, self::PUMPIO];

	// Supported through a connector
	public const ATPROTO   = 'bsky';    // AT Protocol, short name "atproto" (Formerly known as Bluesky)
	public const DIASPORA2 = 'dspc';    // Diaspora connector
	public const DISCOURSE = 'dscs';    // Discourse
	public const PNUT      = 'pnut';    // pnut.io
	public const PUMPIO    = 'pump';    // pump.io
	public const TUMBLR    = 'tmbl';    // Tumblr
	public const TWITTER   = 'twit';    // Twitter

	// Dead protocols
	public const APPNET    = 'apdn';    // app.net - Dead protocol
	public const FACEBOOK  = 'face';    // Facebook API - Not working anymore, API is closed
	public const GPLUS     = 'goog';    // Google+ - Dead in 2019
	public const OSTATUS   = 'stat';    // GNU Social and other OStatus implementations
	public const STATUSNET = 'stac';    // Statusnet connector

	// Currently unsupported
	public const ICALENDAR = 'ical';    // iCalendar
	public const LINKEDIN  = 'lnkd';    // LinkedIn
	public const MYSPACE   = 'mysp';    // MySpace
	public const NEWS      = 'nntp';    // Network News Transfer Protocol
	public const XMPP      = 'xmpp';    // XMPP
	public const ZOT       = 'zot!';    // Zot!

	public const PHANTOM = 'unkn';    // Place holder

	/**
	 * Returns whether the provided protocol supports following
	 *
	 * @param $protocol
	 * @return bool
	 * @throws InternalServerErrorException
	 */
	public static function supportsFollow($protocol): bool
	{
		if (in_array($protocol, self::NATIVE_SUPPORT)) {
			return true;
		}

		$hook_data = [
			'protocol' => $protocol,
			'result'   => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PROTOCOL_SUPPORTS_FOLLOW, $hook_data),
		)->getArray();

		return $hook_data['result'] === true;
	}

	/**
	 * Returns whether the provided protocol supports revoking inbound follows
	 *
	 * @param $protocol
	 * @return bool
	 * @throws InternalServerErrorException
	 */
	public static function supportsRevokeFollow($protocol): bool
	{
		if (in_array($protocol, self::NATIVE_SUPPORT)) {
			return true;
		}

		$hook_data = [
			'protocol' => $protocol,
			'result'   => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PROTOCOL_SUPPORTS_REVOKE_FOLLOW, $hook_data),
		)->getArray();

		return $hook_data['result'] === true;
	}

	/**
	 * Send a follow message to a remote server.
	 *
	 * @param int     $uid      User Id
	 * @param array   $contact  Contact being followed
	 * @param ?string $protocol Expected protocol
	 * @return bool Only returns false in the unlikely case an ActivityPub contact ID doesn't exist (???)
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function follow(int $uid, array $contact, ?string $protocol = null): bool
	{
		$owner = User::getOwnerDataById($uid);
		if (!DBA::isResult($owner)) {
			return true;
		}

		$protocol ??= $contact['protocol'];

		if ($protocol == self::DIASPORA) {
			$contact = Diaspora::sendShare($owner, $contact);
			DI::logger()->notice('share returns: ' . $contact);
		} elseif (in_array($protocol, [self::ACTIVITYPUB, self::DFRN])) {
			$activity_id = Transmitter::activityIDFromContact($contact['id']);
			if (empty($activity_id)) {
				// This really should never happen
				return false;
			}

			$success = Transmitter::sendActivity('Follow', $contact['url'], $owner['uid'], $activity_id);
			DI::logger()->notice('Follow returns: ' . $success);
		}

		return true;
	}

	/**
	 * Sends an unfollow message. Does not remove the contact
	 *
	 * @param array $contact Target public contact (uid = 0) array
	 * @param array $owner   Source owner-view record
	 * @return bool|null true if successful, false if not, null if no remote action was performed
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function unfollow(array $contact, array $owner): ?bool
	{
		if (empty($contact['network'])) {
			DI::logger()->notice('Contact has got no network, we quit here', ['id' => $contact['id']]);
			return null;
		}

		$protocol = $contact['network'];
		if (($protocol == self::DFRN) && !empty($contact['protocol'])) {
			$protocol = $contact['protocol'];
		}

		if ($protocol == self::DIASPORA) {
			return Diaspora::sendUnshare($owner, $contact) > 0;
		} elseif (in_array($protocol, [self::ACTIVITYPUB, self::DFRN])) {
			return Transmitter::sendContactUndo($contact['url'], $contact['id'], $owner);
		}

		// Catch-all hook for connector addons
		$hook_data = [
			'contact' => $contact,
			'uid'     => $owner['uid'],
			'result'  => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::UNFOLLOW_CONTACT, $hook_data),
		)->getArray();

		return $hook_data['result'];
	}

	/**
	 * Revoke an incoming follow from the provided contact
	 *
	 * @param array $contact Target public contact (uid == 0) array
	 * @param array $owner   Source owner-view record
	 * @return bool|null true if successful, false if not, null if no action was performed
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function revokeFollow(array $contact, array $owner): ?bool
	{
		if (empty($contact['network'])) {
			throw new \InvalidArgumentException('Missing network key in contact array');
		}

		$protocol = $contact['network'];
		if ($protocol == self::DFRN && !empty($contact['protocol'])) {
			$protocol = $contact['protocol'];
		}

		if ($protocol == self::ACTIVITYPUB) {
			return Transmitter::sendContactReject($contact['url'], $contact['hub-verify'], $owner);
		}

		// Catch-all hook for connector addons
		$hook_data = [
			'contact' => $contact,
			'uid'     => $owner['uid'],
			'result'  => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::REVOKE_FOLLOW_CONTACT, $hook_data),
		)->getArray();

		return $hook_data['result'];
	}

	/**
	 * Send a block message to a remote server.
	 *
	 * @param array $contact Public contact record to block
	 * @param int   $uid     User issuing the block
	 * @return bool|null true if successful, false if not, null if no action was performed
	 * @throws InternalServerErrorException
	 */
	public static function block(array $contact, int $uid): ?bool
	{
		if (empty($contact['network'])) {
			throw new \InvalidArgumentException('Missing network key in contact array');
		}

		$protocol = $contact['network'];
		if ($protocol == self::DFRN && !empty($contact['protocol'])) {
			$protocol = $contact['protocol'];
		}

		if ($protocol == self::ACTIVITYPUB) {
			$activity_id = Transmitter::activityIDFromContact($contact['id'], $uid);
			if (empty($activity_id)) {
				return false;
			}
			return Transmitter::sendActivity('Block', $contact['url'], $uid, $activity_id);
		}

		// Catch-all hook for connector addons
		$hook_data = [
			'contact' => $contact,
			'uid'     => $uid,
			'result'  => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::BLOCK_CONTACT, $hook_data),
		)->getArray();

		return $hook_data['result'];
	}

	/**
	 * Send an unblock message to a remote server.
	 *
	 * @param array $contact Public contact record to unblock
	 * @param int   $uid     User revoking the block
	 * @return bool|null true if successful, false if not, null if no action was performed
	 * @throws InternalServerErrorException
	 */
	public static function unblock(array $contact, int $uid): ?bool
	{
		$owner = User::getOwnerDataById($uid);
		if (!DBA::isResult($owner)) {
			return false;
		}

		if (empty($contact['network'])) {
			throw new \InvalidArgumentException('Missing network key in contact array');
		}

		$protocol = $contact['network'];
		if ($protocol == self::DFRN && !empty($contact['protocol'])) {
			$protocol = $contact['protocol'];
		}

		if ($protocol == self::ACTIVITYPUB) {
			return Transmitter::sendContactUnblock($contact['url'], $contact['id'], $owner);
		}

		// Catch-all hook for connector addons
		$hook_data = [
			'contact' => $contact,
			'uid'     => $uid,
			'result'  => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::UNBLOCK_CONTACT, $hook_data),
		)->getArray();

		return $hook_data['result'];
	}

	/**
	 * Returns whether the provided protocol supports probing for contacts
	 *
	 * @param $protocol
	 * @return bool
	 * @throws InternalServerErrorException
	 */
	public static function supportsProbe($protocol): bool
	{
		// "Mail" can only be probed for a specific user in a specific condition, so we are ignoring it here.
		if ($protocol == self::MAIL) {
			return false;
		}

		if (in_array($protocol, array_merge(self::NATIVE_SUPPORT, [self::ZOT, self::ATPROTO, self::PHANTOM]))) {
			return true;
		}

		$hook_data = [
			'protocol' => $protocol,
			'result'   => null,
		];

		$eventDispatcher = DI::eventDispatcher();

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PROTOCOL_SUPPORTS_PROBE, $hook_data),
		)->getArray();

		return $hook_data['result'] === true;
	}
}
