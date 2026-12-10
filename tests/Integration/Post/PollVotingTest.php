<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Post;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Post;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Feature\Notification\UserNotification;
use Friendica\Domain\Post\Exception\InvalidVoteException;
use Friendica\Domain\Post\Exception\PollNotFoundException;
use Friendica\Feature\Poll\PollVoting;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Delivery\Worker\UpdatePoll;

final class PollVotingTest extends FixtureTestCase
{
	// Post 20007 of the fixture is a remote post that is visible to user 1042
	private const URI_ID = 20007;
	private const UID    = 1042;

	private PollVoting $voting;

	protected function setUp(): void
	{
		parent::setUp();

		$this->voting = $this->dice->create(PollVoting::class);
	}

	private function createQuestion(bool $multiple = false, string $endTime = ''): void
	{
		Question::update(self::URI_ID, ['multiple' => $multiple, 'end-time' => $endTime ?: DateTimeFormat::utc('now + 1 day')]);
		foreach (['Tacos', 'Pizza', 'Sushi'] as $id => $name) {
			QuestionOption::update(self::URI_ID, $id, ['name' => $name, 'replies' => 0]);
		}
	}

	private function queuedDeliveries(): int
	{
		return DBA::count('workerqueue', ['command' => 'SendPollVote', 'done' => false]);
	}

	public function testVoteStoresTheChoiceAndQueuesTheDelivery(): void
	{
		$this->createQuestion();
		$queued = $this->queuedDeliveries();

		$this->voting->vote(self::URI_ID, self::UID, ['1']);

		self::assertSame([1], DI::pollVoteRepository()->getChoices(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
		self::assertSame($queued + 1, $this->queuedDeliveries());
	}

	public function testVoteStoresSeveralChoicesOnMultipleChoiceQuestions(): void
	{
		$this->createQuestion(true);

		$this->voting->vote(self::URI_ID, self::UID, [2, 0]);

		self::assertSame([0, 2], DI::pollVoteRepository()->getChoices(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
	}

	public function testVoteRejectsSeveralChoicesOnSingleChoiceQuestions(): void
	{
		$this->createQuestion();

		$this->expectException(InvalidVoteException::class);
		$this->voting->vote(self::URI_ID, self::UID, [0, 1]);
	}

	public function testVoteRejectsEmptyChoices(): void
	{
		$this->createQuestion();

		$this->expectException(InvalidVoteException::class);
		$this->voting->vote(self::URI_ID, self::UID, []);
	}

	public function testVoteRejectsUnknownOptions(): void
	{
		$this->createQuestion();

		$this->expectException(InvalidVoteException::class);
		$this->voting->vote(self::URI_ID, self::UID, [7]);
	}

	public function testVoteRejectsEndedQuestions(): void
	{
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 hour'));

		$this->expectException(InvalidVoteException::class);
		$this->voting->vote(self::URI_ID, self::UID, [0]);
	}

	public function testVoteRejectsASecondVote(): void
	{
		$this->createQuestion(true);
		$this->voting->vote(self::URI_ID, self::UID, [0]);

		try {
			$this->voting->vote(self::URI_ID, self::UID, [1]);
			self::fail('The second vote has been accepted');
		} catch (InvalidVoteException) {
			self::assertSame([0], DI::pollVoteRepository()->getChoices(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
		}
	}

	public function testVoteRejectsPostsWithoutQuestion(): void
	{
		$this->expectException(PollNotFoundException::class);
		$this->voting->vote(self::URI_ID, self::UID, [0]);
	}

	public function testVoteRejectsNonNumericChoices(): void
	{
		$this->createQuestion();

		try {
			$this->voting->vote(self::URI_ID, self::UID, ['abc']);
			self::fail('The non numeric choice has been accepted');
		} catch (InvalidVoteException) {
			self::assertFalse(DI::pollVoteRepository()->hasVoted(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
		}
	}

	public function testVoteQueuesOneDeliveryForAllChoices(): void
	{
		$this->createQuestion(true);
		$queued = $this->queuedDeliveries();

		$this->voting->vote(self::URI_ID, self::UID, [2, 0]);

		self::assertSame($queued + 1, $this->queuedDeliveries());
		self::assertTrue(DBA::exists('workerqueue', ['command' => 'SendPollVote', 'parameter' => json_encode([self::UID, self::URI_ID, 2, 0]), 'done' => false]));
	}

	public function testVoteSchedulesTheFinalCheckAfterTheEnd(): void
	{
		$this->createQuestion();

		$this->voting->vote(self::URI_ID, self::UID, [1]);

		$endTime = Question::getByURIId(self::URI_ID)['end-time'];
		$jobs    = DBA::selectToArray('workerqueue', ['next_try'], ['command' => 'UpdatePoll', 'parameter' => json_encode([self::URI_ID, $endTime]), 'done' => false]);
		self::assertCount(1, $jobs);
		self::assertSame(DateTimeFormat::utc($endTime . ' + 5 minutes'), $jobs[0]['next_try']);
	}

	public function testEndedQuestionNotifiesTheVoter(): void
	{
		$this->createQuestion();
		$this->voting->vote(self::URI_ID, self::UID, [1]);
		$endTime = DateTimeFormat::utc('now - 1 minute');
		Question::update(self::URI_ID, ['end-time' => $endTime]);

		UpdatePoll::execute(self::URI_ID, $endTime);

		$notifications = DBA::selectToArray('notification', ['uid'], ['type' => UserNotification::TYPE_POLL, 'target-uri-id' => self::URI_ID]);
		self::assertSame([self::UID], array_map(intval(...), array_column($notifications, 'uid')));
		self::assertSame(0, DBA::count('workerqueue', ['command' => 'Notifier', 'parameter' => json_encode([\Friendica\Delivery\Protocol\Delivery::POST, self::URI_ID, self::UID]), 'done' => false]));
	}

	public function testVoteStoresThePublicPostForTheUser(): void
	{
		$this->createQuestion();
		self::assertFalse(Post::exists(['uri-id' => self::URI_ID, 'uid' => self::UID]));

		$this->voting->vote(self::URI_ID, self::UID, [1]);

		self::assertTrue(Post::exists(['uri-id' => self::URI_ID, 'uid' => self::UID]));
	}

	public function testVoteAddsTheVoteToTheCountsOfRemotePolls(): void
	{
		$this->createQuestion(true);
		Question::update(self::URI_ID, ['voters' => 3]);
		QuestionOption::update(self::URI_ID, 0, ['replies' => 2]);
		QuestionOption::update(self::URI_ID, 1, ['replies' => 1]);

		$this->voting->vote(self::URI_ID, self::UID, [2, 0]);

		self::assertSame([3, 1, 1], array_map(intval(...), array_column(QuestionOption::getByURIId(self::URI_ID), 'replies')));
		self::assertSame(4, (int) Question::getByURIId(self::URI_ID)['voters']);
	}

	public function testVoteCountsTheFirstVoterOfRemotePolls(): void
	{
		$this->createQuestion();
		Question::update(self::URI_ID, ['voters' => 0]);

		$this->voting->vote(self::URI_ID, self::UID, [1]);

		self::assertSame(1, (int) Question::getByURIId(self::URI_ID)['voters']);
	}

	public function testVoteKeepsTheMissingVoterCountOfRemotePolls(): void
	{
		// Some systems only transmit the counts of the options
		$this->createQuestion();
		Question::update(self::URI_ID, ['voters' => 0]);
		QuestionOption::update(self::URI_ID, 0, ['replies' => 5]);

		$this->voting->vote(self::URI_ID, self::UID, [1]);

		self::assertSame(1, (int) QuestionOption::getOption(self::URI_ID, 1)['replies']);
		self::assertSame(0, (int) Question::getByURIId(self::URI_ID)['voters']);
	}

	public function testVoteRejectsTheOwnPoll(): void
	{
		// Post 20001 of the fixture is a local post of user 1042
		Question::update(20001, ['multiple' => false, 'end-time' => DateTimeFormat::utc('now + 1 day')]);
		QuestionOption::update(20001, 0, ['name' => 'Yes', 'replies' => 0]);
		QuestionOption::update(20001, 1, ['name' => 'No', 'replies' => 0]);

		try {
			$this->voting->vote(20001, self::UID, [0]);
			self::fail('The vote on the own poll has been accepted');
		} catch (InvalidVoteException) {
			self::assertFalse(DI::pollVoteRepository()->hasVoted(20001, Contact::getPublicIdByUserId(self::UID)));
		}
	}
}
