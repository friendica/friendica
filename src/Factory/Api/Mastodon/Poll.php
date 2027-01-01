<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Factory\Api\Mastodon;

use Friendica\BaseFactory;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\Post;
use Friendica\Network\HTTPException;
use Friendica\Post\Repository\PollVote;
use Friendica\Util\DateTimeFormat;
use Psr\Log\LoggerInterface;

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
	 * @return \Friendica\Object\Api\Mastodon\Poll
	 * @throws HTTPException\NotFoundException
	 */
	public function createFromId(int $id, int $uid = 0): \Friendica\Object\Api\Mastodon\Poll
	{
		$question = Post\Question::getById($id);
		if (empty($question)) {
			throw new HTTPException\NotFoundException('Poll with id ' . $id . ' not found' . ($uid ? ' for user ' . $uid : '.'));
		}

		if (!Post::exists(Post::excludePrivateCopies(['uri-id' => $question['uri-id'], 'uid' => [0, $uid]]))) {
			throw new HTTPException\NotFoundException('Poll with id ' . $id . ' not found' . ($uid ? ' for user ' . $uid : '.'));
		}

		$question_options = Post\QuestionOption::getByURIId($question['uri-id']);
		if (empty($question_options)) {
			throw new HTTPException\NotFoundException('No options found for Poll with id ' . $id . ' not found' . ($uid ? ' for user ' . $uid : '.'));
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

		return new \Friendica\Object\Api\Mastodon\Poll($question, $options, $expired, $votes, $ownvotes, $voted);
	}
}
