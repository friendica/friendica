<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Worker;

use Friendica\Core\Worker;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Post;
use Friendica\Protocol\ActivityPub\Transmitter;

/**
 * Send the votes of a local user for question options to the author of the question
 */
class SendPollVote
{
	/**
	 * The choices are sent one after another, since some systems (like GoToSocial) reject votes of the same voter that arrive in parallel.
	 *
	 * @param integer $uid        Id of the voting user
	 * @param integer $uri_id     Id of the item-uri table entry of the question
	 * @param integer ...$choices Ids of the question options
	 */
	public static function execute(int $uid, int $uri_id, int ...$choices): void
	{
		$author_id = Contact::getPublicIdByUserId($uid);
		if (empty($author_id)) {
			return;
		}

		$question = Post::selectFirst(['uri', 'author-link'], ['uri-id' => $uri_id]);
		if (empty($question)) {
			return;
		}

		$sent = 0;
		foreach ($choices as $key => $choice) {
			// The vote is gone when the question had been modified in the meantime
			$option = Post\QuestionOption::getOption($uri_id, $choice);
			if (empty($option) || !DI::pollVoteRepository()->exists($uri_id, $choice, $author_id)) {
				continue;
			}

			if (Transmitter::sendQuestionVote($question['uri'], $question['author-link'], $option['name'], $uid)) {
				++$sent;
				continue;
			}

			$pending = array_slice($choices, $key);

			// The choices that already went out mustn't be sent again, so the rest is retried in a new job
			if ($sent > 0) {
				Worker::add(Worker::PRIORITY_HIGH, 'SendPollVote', $uid, $uri_id, ...$pending);
				return;
			}

			// Worker::defer() logs when the retries are exhausted
			if (!Worker::defer()) {
				foreach ($pending as $id) {
					DI::pollVoteRepository()->delete($uri_id, $id, $author_id);
				}
				Post\UserNotification::insertPollVoteFailedNotification($uid, $uri_id);
			}
			return;
		}
	}
}
