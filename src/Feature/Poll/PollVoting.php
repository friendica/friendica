<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Feature\Poll;

use Friendica\Base\L10n\L10n;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Exception\InvalidVoteException;
use Friendica\Domain\Post\Exception\PollNotFoundException;
use Friendica\Domain\Post\Repository\PollVote;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Domain\Contact\UserContact;

/**
 * Voting on polls: votes of local users and votes that remote contacts send for local polls
 */
class PollVoting
{
	/** Type of the form security token of the vote form in the web view */
	public const FORM_TOKEN = 'item_vote';

	/** Fields of a post that are needed to check its audience */
	private const AUDIENCE_FIELDS = ['uid', 'private', 'allow_cid', 'allow_gid', 'deny_cid', 'deny_gid'];

	public function __construct(
		private readonly PollVote $pollVotes,
		private readonly PollScheduler $scheduler,
		private readonly L10n $l10n,
	) {}

	/**
	 * Store the votes of a local user
	 *
	 * Votes on a local poll are counted directly. Votes on a remote poll are delivered to its author in the background.
	 *
	 * @param int   $uriId   Id of the item-uri table entry of the question
	 * @param int   $uid     Id of the voting user
	 * @param array $choices Ids of the selected options, as sent by the client
	 * @throws PollNotFoundException if the poll isn't visible to the user
	 * @throws InvalidVoteException  if the votes aren't valid
	 * @throws \Exception
	 */
	public function vote(int $uriId, int $uid, array $choices): void
	{
		$question = Post::selectFirstForUser($uid, ['parent-uri-id', 'question-id', 'question-multiple', 'question-end-time'], ['uri-id' => $uriId, 'uid' => [0, $uid]]);
		$authorId = Contact::getPublicIdByUserId($uid);
		if (empty($question['question-id']) || empty($authorId)) {
			throw new PollNotFoundException();
		}

		if ($this->hasEnded($question['question-end-time'] ?? null)) {
			throw new InvalidVoteException($this->l10n->t('The poll has already ended.'));
		}

		// Like on Mastodon, the author of a poll can't vote on it
		if (Post::exists(['uri-id' => $uriId, 'origin' => true, 'author-id' => $authorId])) {
			throw new InvalidVoteException($this->l10n->t('You can\'t vote on your own poll.'));
		}

		if (array_filter($choices, fn ($choice): bool => filter_var($choice, FILTER_VALIDATE_INT) === false)) {
			throw new InvalidVoteException($this->l10n->t('Invalid choice.'));
		}

		$choices = array_values(array_unique(array_map(intval(...), $choices)));
		if (empty($choices) || (!$question['question-multiple'] && count($choices) > 1)) {
			throw new InvalidVoteException($this->l10n->t('Invalid number of choices.'));
		}

		if (array_diff($choices, array_column(QuestionOption::getByURIId($uriId), 'id'))) {
			throw new InvalidVoteException($this->l10n->t('Invalid choice.'));
		}

		if (!$this->pollVotes->insertFirstVotes($uriId, $authorId, $choices)) {
			throw new InvalidVoteException($this->l10n->t('You have already voted on this poll.'));
		}

		if (!Post::exists(['uri-id' => $question['parent-uri-id'], 'uid' => $uid])) {
			Item::storeForUserByUriId($question['parent-uri-id'], $uid, ['post-reason' => Item::PR_ACTIVITY]);
		}

		if (Post::exists(['uri-id' => $uriId, 'origin' => true])) {
			$this->updateCounts($uriId);
			$this->distributeCounts($uriId);
			return;
		}

		$this->addVotesToRemoteCounts($uriId, $choices);
		$this->scheduler->scheduleDelivery($uid, $uriId, $choices);

		// The final counts are fetched and the voter is notified after the poll has ended
		$this->scheduler->scheduleFinalCheck($uriId, (string) ($question['question-end-time'] ?? ''));
	}

	/**
	 * Store a vote that a contact sent for a local poll
	 *
	 * Votes of blocked contacts or contacts that aren't allowed to see the poll, votes on ended polls, unknown options
	 * and repeated votes on single choice polls are ignored. Polls that are addressed to a group accept the votes of its members.
	 *
	 * @param int    $uriId    Id of the item-uri table entry of the question
	 * @param int    $authorId Public contact id (uid=0) of the voter
	 * @param string $name     Name of the selected option
	 * @return bool false if the vote has been ignored
	 * @throws \Exception
	 */
	public function receive(int $uriId, int $authorId, string $name): bool
	{
		$question = Question::getByURIId($uriId, ['multiple', 'end-time']);
		if (empty($question) || $this->hasEnded($question['end-time'])) {
			return false;
		}

		$post = Post::selectFirst(self::AUDIENCE_FIELDS, ['uri-id' => $uriId, 'origin' => true]);
		if (empty($post) || !$this->isAllowedToVote($post, $this->getAudience($post), $authorId)) {
			return false;
		}

		$choice = array_search($name, array_column(QuestionOption::getByURIId($uriId), 'name', 'id'), true);
		if ($choice === false) {
			return false;
		}

		// Each choice of a multiple choice vote arrives on its own, a single choice poll only accepts the first one
		$stored = $question['multiple']
			? $this->pollVotes->insert($uriId, (int) $choice, $authorId)
			: $this->pollVotes->insertFirstVotes($uriId, $authorId, [(int) $choice]);
		if (!$stored) {
			return false;
		}

		$this->updateCounts($uriId);
		$this->distributeCounts($uriId);
		return true;
	}

	/**
	 * Fetch the remote and local voters of a local poll that are still allowed to see it.
	 * Voters that have been blocked or removed from the audience in the meantime aren't returned.
	 *
	 * @param int $uriId Id of the item-uri table entry of the question
	 * @return int[] Public contact ids (uid=0) of the voters
	 * @throws \Exception
	 */
	public function getAllowedVoterIds(int $uriId): array
	{
		$post = Post::selectFirst(self::AUDIENCE_FIELDS, ['uri-id' => $uriId, 'origin' => true]);
		if (empty($post)) {
			return [];
		}

		$audience = $this->getAudience($post);
		return array_values(array_filter($this->pollVotes->getVoterIds($uriId), fn (int $voterId): bool => $this->isAllowedToSee($post, $audience, $voterId)));
	}

	/**
	 * Fetch the contacts a private post is addressed to
	 *
	 * @param array $post Post with the fields of AUDIENCE_FIELDS
	 * @return int[]|null Contact ids of the audience, null for a post that isn't private
	 * @throws \Exception
	 */
	private function getAudience(array $post): ?array
	{
		if ((int) $post['private'] !== Item::PRIVATE) {
			return null;
		}

		return array_map(intval(...), Item::enumeratePermissions($post));
	}

	/**
	 * Check if a contact is allowed to vote on a local poll
	 *
	 * The members of a group aren't known, so a private poll that is addressed to a group accepts the votes of every
	 * contact that isn't blocked. These voters don't get the counts directly, the group distributes them to its members.
	 *
	 * @param array      $post      Post with the fields of AUDIENCE_FIELDS
	 * @param int[]|null $audience  Contact ids of the audience of a private post, null for a post that isn't private
	 * @param int        $contactId Public contact id (uid=0)
	 * @throws \Exception
	 */
	private function isAllowedToVote(array $post, ?array $audience, int $contactId): bool
	{
		if (!empty($audience) && Contact::exists(['id' => $audience, 'contact-type' => Contact::TYPE_COMMUNITY])) {
			return !$this->isBlocked($post, $contactId);
		}

		return $this->isAllowedToSee($post, $audience, $contactId);
	}

	/**
	 * Check if a contact is allowed to see a local post: it mustn't be blocked, and a private post has to be addressed to it
	 *
	 * @param array      $post      Post with the fields of AUDIENCE_FIELDS
	 * @param int[]|null $audience  Contact ids of the audience of a private post, null for a post that isn't private
	 * @param int        $contactId Public contact id (uid=0)
	 * @throws \Exception
	 */
	private function isAllowedToSee(array $post, ?array $audience, int $contactId): bool
	{
		if ($this->isBlocked($post, $contactId)) {
			return false;
		}

		if ($audience === null) {
			return true;
		}

		// The permissions can contain the public contact as well as the user contact
		$ids = array_filter([$contactId, (int) (Contact::getPublicAndUserContactID($contactId, (int) $post['uid'])['user'] ?? 0)]);
		return !empty(array_intersect($ids, $audience));
	}

	/**
	 * @param array $post      Post with the field uid
	 * @param int   $contactId Public contact id (uid=0)
	 * @return bool true if the contact is blocked by the system or by the author of the post
	 * @throws \Exception
	 */
	private function isBlocked(array $post, int $contactId): bool
	{
		return Contact::isBlocked($contactId) || UserContact::isBlocked($contactId, (int) $post['uid']);
	}

	/**
	 * Transmit the counts of a local poll. Hidden counts are only transmitted when the poll ends.
	 *
	 * @throws \Exception
	 */
	private function distributeCounts(int $uriId): void
	{
		if (empty(Question::getByURIId($uriId, ['hide-totals'])['hide-totals'])) {
			$this->scheduler->scheduleUpdate($uriId);
		}
	}

	/**
	 * Update the vote counts of a local poll from the stored votes
	 *
	 * @throws \Exception
	 */
	private function updateCounts(int $uriId): void
	{
		$counts = $this->pollVotes->countVotesPerChoice($uriId);
		foreach (QuestionOption::getByURIId($uriId) as $option) {
			QuestionOption::update($uriId, (int) $option['id'], ['replies' => $counts[(int) $option['id']] ?? 0], false);
		}

		Question::update($uriId, ['voters' => $this->pollVotes->countVoters($uriId)], false);
	}

	/**
	 * Add the votes of a local user to the counts of a remote poll, so the user sees the vote right away.
	 * The next update of the poll from the remote system replaces the counts with the real ones.
	 *
	 * @param int   $uriId      Id of the item-uri table entry of the question
	 * @param int[] $choices    Ids of the selected options
	 * @param bool  $countVoter false if the user is already counted as a voter
	 * @throws \Exception
	 */
	public function addVotesToRemoteCounts(int $uriId, array $choices, bool $countVoter = true): void
	{
		$voters  = (int) (Question::getByURIId($uriId, ['voters'])['voters'] ?? 0);
		$replies = 0;
		foreach (QuestionOption::getByURIId($uriId) as $option) {
			$replies += (int) $option['replies'];
			if (in_array((int) $option['id'], $choices, true)) {
				QuestionOption::update($uriId, (int) $option['id'], ['replies' => (int) $option['replies'] + 1], false);
			}
		}

		// Some systems don't transmit the number of voters, then it stays empty
		if ($countVoter && (($voters > 0) || ($replies === 0))) {
			Question::update($uriId, ['voters' => $voters + 1], false);
		}
	}

	private function hasEnded(?string $endTime): bool
	{
		return !empty($endTime) && ($endTime > DBA::NULL_DATETIME) && ($endTime < DateTimeFormat::utcNow());
	}
}
