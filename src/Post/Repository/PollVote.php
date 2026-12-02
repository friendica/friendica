<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Post\Repository;

use Friendica\Database\Database;
use Friendica\Util\DateTimeFormat;

/**
 * Votes of local users and remote contacts on the options of a poll ("post-question-vote")
 *
 * A vote is identified by the poll (uri-id of the question), the option (its id within the poll)
 * and the voter (public contact id, uid=0). A voter has one row per selected option.
 */
class PollVote
{
	public function __construct(
		private readonly Database $database,
	) {}

	/**
	 * Store the first votes of a voter on a poll
	 *
	 * The check for existing votes and the inserts run in a transaction that locks the poll,
	 * so parallel requests of the same voter can't both store votes.
	 *
	 * @param int   $uriId    Id of the item-uri table entry of the question
	 * @param int   $authorId Public contact id (uid=0) of the voter
	 * @param int[] $choices  Ids of the selected options
	 * @return bool false if the voter already voted on the poll
	 * @throws \Exception
	 */
	public function insertFirstVotes(int $uriId, int $authorId, array $choices): bool
	{
		$this->database->transaction();
		try {
			// Locks the question row until the end of the transaction
			$this->database->close($this->database->p("SELECT `uri-id` FROM `post-question` WHERE `uri-id` = ? FOR UPDATE", $uriId));

			if ($this->hasVoted($uriId, $authorId)) {
				$this->database->rollback();
				return false;
			}

			foreach ($choices as $choice) {
				if (!$this->insert($uriId, $choice, $authorId)) {
					$this->database->rollback();
					return false;
				}
			}

			return $this->database->commit();
		} catch (\Throwable $e) {
			$this->database->rollback();
			throw $e;
		}
	}

	/**
	 * Store a vote for a poll option
	 *
	 * @param int $uriId    Id of the item-uri table entry of the question
	 * @param int $choice   Id of the option
	 * @param int $authorId Public contact id (uid=0) of the voter
	 * @return bool false if the vote already existed
	 * @throws \Exception
	 */
	public function insert(int $uriId, int $choice, int $authorId): bool
	{
		return $this->database->insert('post-question-vote', [
			'uri-id'    => $uriId,
			'id'        => $choice,
			'author-id' => $authorId,
			'created'   => DateTimeFormat::utcNow(),
		], Database::INSERT_IGNORE);
	}

	/**
	 * @param int $uriId    Id of the item-uri table entry of the question
	 * @param int $choice   Id of the option
	 * @param int $authorId Public contact id (uid=0) of the voter
	 * @throws \Exception
	 */
	public function delete(int $uriId, int $choice, int $authorId): bool
	{
		return $this->database->delete('post-question-vote', ['uri-id' => $uriId, 'id' => $choice, 'author-id' => $authorId]);
	}

	/**
	 * Remove all votes on a poll
	 *
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @throws \Exception
	 */
	public function deleteByUriId(int $uriId): bool
	{
		return $this->database->delete('post-question-vote', ['uri-id' => $uriId]);
	}

	/**
	 * @param int $uriId    Id of the item-uri table entry of the question
	 * @param int $choice   Id of the option
	 * @param int $authorId Public contact id (uid=0) of the voter
	 * @throws \Exception
	 */
	public function exists(int $uriId, int $choice, int $authorId): bool
	{
		return $this->database->exists('post-question-vote', ['uri-id' => $uriId, 'id' => $choice, 'author-id' => $authorId]);
	}

	/**
	 * @param int $uriId    Id of the item-uri table entry of the question
	 * @param int $authorId Public contact id (uid=0) of the voter
	 * @throws \Exception
	 */
	public function hasVoted(int $uriId, int $authorId): bool
	{
		return $this->database->exists('post-question-vote', ['uri-id' => $uriId, 'author-id' => $authorId]);
	}

	/**
	 * @param int $uriId    Id of the item-uri table entry of the question
	 * @param int $authorId Public contact id (uid=0) of the voter
	 * @return int[] Ids of the options the voter voted for, in ascending order
	 * @throws \Exception
	 */
	public function getChoices(int $uriId, int $authorId): array
	{
		$votes = $this->database->selectToArray('post-question-vote', ['id'], ['uri-id' => $uriId, 'author-id' => $authorId], ['order' => ['id']]);
		return array_map(intval(...), array_column($votes, 'id'));
	}

	/**
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @return bool true if anyone has voted on the poll
	 * @throws \Exception
	 */
	public function hasVotes(int $uriId): bool
	{
		return $this->database->exists('post-question-vote', ['uri-id' => $uriId]);
	}

	/**
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @return int[] Public contact ids (uid=0) of the voters
	 * @throws \Exception
	 */
	public function getVoterIds(int $uriId): array
	{
		$voters = $this->database->toArray($this->database->p("SELECT DISTINCT `author-id` FROM `post-question-vote` WHERE `uri-id` = ?", $uriId));
		return array_map(intval(...), array_column($voters, 'author-id'));
	}

	/**
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @return int[] Ids of the local users that voted on the poll
	 * @throws \Exception
	 */
	public function getLocalVoterUids(int $uriId): array
	{
		// Votes are stored with the public contact, local users are found via their self contact with the same uri-id
		$voters = $this->database->toArray($this->database->p(
			"SELECT DISTINCT `self`.`uid` FROM `post-question-vote`
				INNER JOIN `contact` AS `public` ON `public`.`id` = `post-question-vote`.`author-id` AND `public`.`uid` = 0
				INNER JOIN `contact` AS `self` ON `self`.`uri-id` = `public`.`uri-id` AND `self`.`self`
				WHERE `post-question-vote`.`uri-id` = ?",
			$uriId,
		));

		return array_map(intval(...), array_column($voters, 'uid'));
	}

	/**
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @return array<int, int> Number of votes, keyed by the option id. Options without votes are missing.
	 * @throws \Exception
	 */
	public function countVotesPerChoice(int $uriId): array
	{
		$counts = [];
		$votes  = $this->database->p("SELECT `id`, COUNT(*) AS `votes` FROM `post-question-vote` WHERE `uri-id` = ? GROUP BY `id`", $uriId);
		while ($vote = $this->database->fetch($votes)) {
			$counts[(int) $vote['id']] = (int) $vote['votes'];
		}
		$this->database->close($votes);

		return $counts;
	}

	/**
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @return int Number of distinct voters of the poll
	 * @throws \Exception
	 */
	public function countVoters(int $uriId): int
	{
		$voters = $this->database->fetchFirst("SELECT COUNT(DISTINCT `author-id`) AS `voters` FROM `post-question-vote` WHERE `uri-id` = ?", $uriId);
		return (int) ($voters['voters'] ?? 0);
	}
}
