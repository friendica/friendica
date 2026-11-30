<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Worker;

use Friendica\Core\Worker;
use Friendica\Model\Post;
use Friendica\Protocol\Delivery;
use Friendica\Util\DateTimeFormat;

/**
 * Transmit the current vote counts of a local poll and notify the local users when a poll has ended
 */
class UpdatePoll
{
	/**
	 * @param integer $uri_id  Id of the item-uri table entry of the question
	 * @param bool    $closing true when the poll has ended
	 */
	public static function execute(int $uri_id, bool $closing = false): void
	{
		if ($closing) {
			$question = Post\Question::getByURIId($uri_id, ['end-time']);
			if (empty($question) || ($question['end-time'] > DateTimeFormat::utcNow())) {
				return;
			}

			Post\UserNotification::insertPollNotifications($uri_id);
		}

		$post = Post::selectFirst(['uid'], ['uri-id' => $uri_id, 'origin' => true, 'deleted' => false]);
		if (empty($post)) {
			return;
		}

		Worker::add(Worker::PRIORITY_HIGH, 'Notifier', Delivery::POST, $uri_id, (int) $post['uid']);
	}
}
