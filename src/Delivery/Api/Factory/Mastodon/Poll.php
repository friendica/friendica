<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Repository\PollVote;
use Friendica\Base\Util\DateTimeFormat;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;

class Poll extends BaseFactory
{
	public function __construct(
		LoggerInterface $logger,
		private readonly PollVote $pollVotes,
	) {
		parent::__construct($logger);
	}

	/**
	 * @param int $id  Id the question
	 * @param int $uid Item user
	 *
	 * @return \Friendica\Delivery\Api\Object\Mastodon\Poll
	 * @throws NotFoundException
	 */
	public function createFromId(int $id, int $uid = 0): \Friendica\Delivery\Api\Object\Mastodon\Poll
	{
		$question = Question::getById($id);
		if (empty($question)) {
			throw new NotFoundException('Poll with id ' . $id . ' not found' . ($uid ? ' for user ' . $uid : '.'));
		}

		if (!Post::exists(['uri-id' => $question['uri-id'], 'uid' => [0, $uid]])) {
			throw new NotFoundException('Poll with id ' . $id . ' not found' . ($uid ? ' for user ' . $uid : '.'));
		}

		$question_options = QuestionOption::getByURIId($question['uri-id']);
		if (empty($question_options)) {
			throw new NotFoundException('No options found for Poll with id ' . $id . ' not found' . ($uid ? ' for user ' . $uid : '.'));
		}

		$expired = false;

		if (!empty($question['end-time']) && ($question['end-time'] > DBA::NULL_DATETIME)) {
			$expired = DateTimeFormat::utcNow() > DateTimeFormat::utc($question['end-time']);
		} else {
			$question['end-time'] = null;
		}

		$hidden = !empty($question['hide-totals']) && !$expired && !Post::exists(['uri-id' => $question['uri-id'], 'uid' => $uid, 'origin' => true]);

		$votes   = 0;
		$options = [];

		foreach ($question_options as $option) {
			$options[$option['id']] = ['title' => $option['name'], 'votes_count' => $hidden ? null : $option['replies']];
			$votes += $option['replies'];
		}

		if (empty($uid)) {
			$ownvotes = null;
			$voted    = null;
		} else {
			$author_id = Contact::getPublicIdByUserId($uid);
			$ownvotes  = $author_id ? $this->pollVotes->getChoices($question['uri-id'], $author_id) : [];

			// Like on Mastodon, the author counts as having voted, so clients don't offer the vote
			$voted = !empty($ownvotes) || ($author_id && Post::exists(['uri-id' => $question['uri-id'], 'origin' => true, 'author-id' => $author_id]));
		}

		return new \Friendica\Delivery\Api\Object\Mastodon\Poll($question, $options, $expired, $votes, $ownvotes, $voted);
	}
}
