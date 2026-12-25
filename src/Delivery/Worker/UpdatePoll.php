<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Worker;

use Friendica\Base\Queue\Worker;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Delivery\Protocol\Delivery;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Notification\UserNotification;

/**
 * Transmit the current vote counts of a local poll and notify the local users when a poll has ended
 */
class UpdatePoll
{
	/**
	 * @param integer $uri_id   Id of the item-uri table entry of the question
	 * @param string  $end_time End time of the poll when it has to be closed, empty to only transmit the vote counts
	 */
	public static function execute(int $uri_id, string $end_time = ''): void
	{
		$post = Post::selectFirst(['uid'], ['uri-id' => $uri_id, 'origin' => true, 'deleted' => false]);

		if ($end_time !== '') {
			$question = Question::getByURIId($uri_id, ['end-time']);
			if (!self::hasEndedAt($question, $end_time)) {
				return;
			}

			// The final counts of a remote poll are fetched before the local voters are notified, like Mastodon does it.
			// The end time might have been changed in the meantime.
			if (empty($post) && Processor::refreshQuestionByUriId($uri_id)) {
				$question = Question::getByURIId($uri_id, ['end-time']);
				if (!self::hasEndedAt($question, $end_time)) {
					return;
				}
			}

			UserNotification::insertPollNotifications($uri_id);
		}

		if (empty($post)) {
			return;
		}

		Worker::add(Worker::PRIORITY_HIGH, 'Notifier', Delivery::POST, $uri_id, (int) $post['uid']);
	}

	/**
	 * The job of an end time that has been changed in the meantime is outdated
	 *
	 * @param array $question Question with the field end-time, empty if it doesn't exist
	 */
	private static function hasEndedAt(array $question, string $end_time): bool
	{
		return !empty($question) && ($question['end-time'] === $end_time) && ($end_time <= DateTimeFormat::utcNow());
	}
}
