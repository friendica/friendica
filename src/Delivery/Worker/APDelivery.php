<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Queue\Worker;
use Friendica\DI;
use Friendica\Domain\Post\Post;
use Friendica\Domain\User\User;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Delivery\Protocol\ActivityPub\Delivery;
use Friendica\Feature\Outbox\DeliveryData;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;

class APDelivery
{
	/**
	 * Delivers ActivityPub messages
	 *
	 * @param string  $cmd       One of the Worker\Delivery constant values
	 * @param integer $item_id   0 if no item is involved (like Delivery::REMOVAL and Delivery::PROFILEUPDATE)
	 * @param string  $inbox     The URL of the recipient profile
	 * @param integer $uid       The ID of the user who triggered this delivery
	 * @param array   $receivers The contact IDs related to the inbox URL for contact archival housekeeping
	 * @param int     $uri_id    URI-ID of item to be transmitted
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function execute(string $cmd, int $item_id, string $inbox, int $uid, array $receivers = [], int $uri_id = 0)
	{
		if (Transmitter::archivedInbox($inbox)) {
			DI::logger()->info('Inbox is archived', ['cmd' => $cmd, 'inbox' => $inbox, 'id' => $item_id, 'uri-id' => $uri_id, 'uid' => $uid]);
			if (empty($uri_id) && !empty($item_id)) {
				$item   = Post::selectFirst(['uri-id'], ['id' => $item_id]);
				$uri_id = $item['uri-id'] ?? 0;
			}
			if (empty($uri_id)) {
				$posts   = \Friendica\Feature\Outbox\Delivery::selectForInbox($inbox);
				$uri_ids = array_column($posts, 'uri-id');
			} else {
				$uri_ids = [$uri_id];
			}

			foreach ($uri_ids as $uri_id) {
				\Friendica\Feature\Outbox\Delivery::remove($uri_id, $inbox);
				DeliveryData::incrementQueueFailed($uri_id);
			}
			return;
		}

		DI::logger()->debug('Invoked', ['cmd' => $cmd, 'inbox' => $inbox, 'id' => $item_id, 'uri-id' => $uri_id, 'uid' => $uid]);

		if (empty($uri_id)) {
			$result  = Delivery::deliver($inbox);
			$success = $result['success'];
			$drop    = false;
			$uri_ids = $result['uri_ids'];
		} else {
			$owner = User::getOwnerDataById($uid);
			if (!$owner) {
				\Friendica\Feature\Outbox\Delivery::remove($uri_id, $inbox);
				\Friendica\Feature\Outbox\Delivery::incrementFailed($uri_id, $inbox);
				return;
			}

			$result  = Delivery::deliverToInbox($cmd, $item_id, $inbox, $owner, $receivers, $uri_id);
			$success = $result['success'];
			$drop    = $result['drop'];
			$uri_ids = [$uri_id];
		}

		if (!$drop && !$success && !Worker::defer() && !empty($uri_ids)) {
			foreach ($uri_ids as $uri_id) {
				\Friendica\Feature\Outbox\Delivery::remove($uri_id, $inbox);
				DeliveryData::incrementQueueFailed($uri_id);
			}
		}
	}
}
