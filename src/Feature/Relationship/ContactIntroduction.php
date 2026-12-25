<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Feature\Relationship;

use Friendica\Feature\Relationship\Introduction\Entity;
use Friendica\Domain\Contact\Protocol;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\User;
use Friendica\Delivery\Protocol\Diaspora;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;

class ContactIntroduction
{
	/**
	 * Confirms a follow request and sends a notice to the remote contact.
	 *
	 * @param Entity\Introduction $introduction
	 * @param bool                $duplex       Is it a follow back?
	 * @param bool|null           $hidden       Should this contact be hidden? null = no change
	 *
	 * @throws InternalServerErrorException
	 * @throws NotFoundException
	 * @throws \ImagickException
	 */
	public static function confirm(Entity\Introduction $introduction, bool $duplex = false, ?bool $hidden = null): void
	{
		DI::logger()->info('Confirming follower', ['cid' => $introduction->cid]);

		$contact = Contact::selectFirst([], ['id' => $introduction->cid, 'uid' => $introduction->uid]);

		if (!$contact) {
			throw new NotFoundException('Contact record not found.');
		}

		$newRelation = $contact['rel'];
		$writable    = $contact['writable'];

		if (!empty($contact['protocol'])) {
			$protocol = $contact['protocol'];
		} else {
			$protocol = $contact['network'];
		}

		if ($protocol == Protocol::ACTIVITYPUB) {
			Transmitter::sendContactAccept($contact['url'], $contact['hub-verify'], $contact['uid']);
		}

		if (in_array($protocol, [Protocol::DIASPORA, Protocol::ACTIVITYPUB])) {
			if ($duplex) {
				$newRelation = Contact::FRIEND;
			} else {
				$newRelation = Contact::FOLLOWER;
			}

			if ($newRelation != Contact::FOLLOWER) {
				$writable = 1;
			}
		}

		$fields = [
			'name-date' => DateTimeFormat::utcNow(),
			'uri-date'  => DateTimeFormat::utcNow(),
			'blocked'   => false,
			'pending'   => false,
			'protocol'  => $protocol,
			'writable'  => $writable,
			'hidden'    => $hidden ?? $contact['hidden'],
			'rel'       => $newRelation,
		];
		Contact::update($fields, ['id' => $contact['id']]);

		if ($newRelation == Contact::FRIEND) {
			if ($protocol == Protocol::DIASPORA) {
				$ret = Diaspora::sendShare(User::getById($contact['uid']), $contact);
				DI::logger()->info('share returns', ['return' => $ret]);
			} elseif ($protocol == Protocol::ACTIVITYPUB) {
				Transmitter::sendActivity('Follow', $contact['url'], $contact['uid']);
			}
		}
	}

	/**
	 * Discards the introduction and sends a rejection message to AP contacts.
	 *
	 * @param Entity\Introduction $introduction
	 *
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function discard(Entity\Introduction $introduction): void
	{
		// Suggestions are only deleted. A reject would go to the person who made the suggestion
		if ($introduction->sid) {
			return;
		}

		$contact = Contact::selectFirst([], ['id' => $introduction->cid, 'uid' => $introduction->uid]);
		if (!empty($contact)) {
			if (!empty($contact['protocol'])) {
				$protocol = $contact['protocol'];
			} else {
				$protocol = $contact['network'];
			}

			if ($protocol == Protocol::ACTIVITYPUB) {
				$owner = User::getOwnerDataById($contact['uid']);
				if ($owner) {
					Transmitter::sendContactReject($contact['url'], $contact['hub-verify'], $owner);
				}
			}
		}
	}
}
