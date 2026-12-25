<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Queue\Worker;
use Friendica\DI;
use Friendica\Delivery\Protocol\Delivery;
use Friendica\Delivery\Protocol\Diaspora;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;

/**
 * Send updated profile data to Diaspora and ActivityPub
 */
class ProfileUpdate
{
	/**
	 * Sends updated profile data to Diaspora and ActivityPub
	 *
	 * @param int $uid User id (optional, default: 0)
	 * @return void
	 */
	public static function execute(int $uid = 0)
	{
		if (empty($uid)) {
			return;
		}

		$appHelper = DI::appHelper();

		$inboxes = Transmitter::fetchTargetInboxesforUser($uid);

		foreach ($inboxes as $inbox => $receivers) {
			DI::logger()->info('Profile update for user ' . $uid . ' to ' . $inbox . ' via ActivityPub');
			Worker::add(
				['priority' => $appHelper->getQueueValue('priority'), 'created' => $appHelper->getQueueValue('created'), 'dont_fork' => true],
				'APDelivery',
				Delivery::PROFILEUPDATE,
				0,
				$inbox,
				$uid,
				$receivers,
			);
		}

		Diaspora::sendProfile($uid);
	}
}
