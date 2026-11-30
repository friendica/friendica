<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Post;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Post\Question;
use Friendica\Model\Post\QuestionOption;
use Friendica\Model\Post\QuestionVote;
use Friendica\Model\Post\UserNotification;
use Friendica\Network\HTTPException;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Worker\UpdatePoll;

class QuestionVoteTest extends FixtureTestCase
{
	// Post 7 of the fixture is a remote post that is visible to user 42
	private const URI_ID = 7;
	private const UID    = 42;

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

	private function createUriId(): int
	{
		DBA::insert('item-uri', ['uri' => 'https://friendica.local/objects/' . uniqid()]);
		return DBA::lastInsertId();
	}

	private function createPublicContact(string $baseurl = 'https://friendica.local'): int
	{
		$url = $baseurl . '/profile/' . uniqid();
		DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => $url]);
		return DBA::lastInsertId();
	}

	public function testHasNotVotedInitially(): void
	{
		self::assertFalse(QuestionVote::hasVoted($this->createUriId(), $this->createPublicContact()));
	}

	public function testAddRecordsAVote(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue(QuestionVote::add($uriId, 1, $authorId));
		self::assertTrue(QuestionVote::hasVoted($uriId, $authorId));
	}

	public function testAddIgnoresDuplicates(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue(QuestionVote::add($uriId, 1, $authorId));
		self::assertFalse(QuestionVote::add($uriId, 1, $authorId));
		self::assertSame(1, DBA::count('post-question-vote', ['uri-id' => $uriId, 'author-id' => $authorId]));
	}

	public function testAddAllowsSeveralOptionsPerVoter(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue(QuestionVote::add($uriId, 1, $authorId));
		self::assertTrue(QuestionVote::add($uriId, 2, $authorId));
		self::assertSame(2, DBA::count('post-question-vote', ['uri-id' => $uriId, 'author-id' => $authorId]));
	}

	public function testLocalAndRemoteVotersAreStoredSideBySide(): void
	{
		$uriId  = $this->createUriId();
		$local  = $this->createPublicContact('https://friendica.local');
		$remote = $this->createPublicContact('https://mastodon.example');

		self::assertTrue(QuestionVote::add($uriId, 0, $local));
		self::assertTrue(QuestionVote::add($uriId, 0, $remote));
		self::assertSame(2, DBA::count('post-question-vote', ['uri-id' => $uriId, 'id' => 0]));
	}

	public function testHasVotedIsScopedToTheQuestion(): void
	{
		$uriIdA   = $this->createUriId();
		$uriIdB   = $this->createUriId();
		$authorId = $this->createPublicContact();

		QuestionVote::add($uriIdA, 1, $authorId);

		self::assertTrue(QuestionVote::hasVoted($uriIdA, $authorId));
		self::assertFalse(QuestionVote::hasVoted($uriIdB, $authorId));
	}

	public function testDeleteRemovesOnlyTheGivenOption(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		QuestionVote::add($uriId, 1, $authorId);
		QuestionVote::add($uriId, 2, $authorId);
		QuestionVote::delete($uriId, 1, $authorId);

		self::assertSame(1, DBA::count('post-question-vote', ['uri-id' => $uriId, 'author-id' => $authorId]));
		self::assertTrue(QuestionVote::hasVoted($uriId, $authorId));
	}

	public function testDeleteByURIIdRemovesAllVotesOfTheQuestion(): void
	{
		$uriIdA   = $this->createUriId();
		$uriIdB   = $this->createUriId();
		$authorId = $this->createPublicContact();

		QuestionVote::add($uriIdA, 0, $authorId);
		QuestionVote::add($uriIdA, 1, $this->createPublicContact());
		QuestionVote::add($uriIdB, 0, $authorId);
		QuestionVote::deleteByURIId($uriIdA);

		self::assertSame(0, DBA::count('post-question-vote', ['uri-id' => $uriIdA]));
		self::assertTrue(QuestionVote::hasVoted($uriIdB, $authorId));
	}

	public function testVoteStoresTheChoiceAndQueuesTheDelivery(): void
	{
		$this->createQuestion();
		$queued = $this->queuedDeliveries();

		QuestionVote::vote(self::URI_ID, self::UID, ['1'], DI::l10n());

		self::assertSame([1], QuestionVote::getChoices(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
		self::assertSame($queued + 1, $this->queuedDeliveries());
	}

	public function testVoteStoresSeveralChoicesOnMultipleChoiceQuestions(): void
	{
		$this->createQuestion(true);

		QuestionVote::vote(self::URI_ID, self::UID, [2, 0], DI::l10n());

		self::assertSame([0, 2], QuestionVote::getChoices(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
	}

	public function testVoteRejectsSeveralChoicesOnSingleChoiceQuestions(): void
	{
		$this->createQuestion();

		$this->expectException(HTTPException\UnprocessableEntityException::class);
		QuestionVote::vote(self::URI_ID, self::UID, [0, 1], DI::l10n());
	}

	public function testVoteRejectsEmptyChoices(): void
	{
		$this->createQuestion();

		$this->expectException(HTTPException\UnprocessableEntityException::class);
		QuestionVote::vote(self::URI_ID, self::UID, [], DI::l10n());
	}

	public function testVoteRejectsUnknownOptions(): void
	{
		$this->createQuestion();

		$this->expectException(HTTPException\UnprocessableEntityException::class);
		QuestionVote::vote(self::URI_ID, self::UID, [7], DI::l10n());
	}

	public function testVoteRejectsEndedQuestions(): void
	{
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 hour'));

		$this->expectException(HTTPException\UnprocessableEntityException::class);
		QuestionVote::vote(self::URI_ID, self::UID, [0], DI::l10n());
	}

	public function testVoteRejectsASecondVote(): void
	{
		$this->createQuestion(true);
		QuestionVote::vote(self::URI_ID, self::UID, [0], DI::l10n());

		try {
			QuestionVote::vote(self::URI_ID, self::UID, [1], DI::l10n());
			self::fail('The second vote has been accepted');
		} catch (HTTPException\UnprocessableEntityException) {
			self::assertSame([0], QuestionVote::getChoices(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
		}
	}

	public function testVoteRejectsPostsWithoutQuestion(): void
	{
		$this->expectException(HTTPException\NotFoundException::class);
		QuestionVote::vote(self::URI_ID, self::UID, [0], DI::l10n());
	}

	public function testVoteRejectsNonNumericChoices(): void
	{
		$this->createQuestion();

		try {
			QuestionVote::vote(self::URI_ID, self::UID, ['abc'], DI::l10n());
			self::fail('The non numeric choice has been accepted');
		} catch (HTTPException\UnprocessableEntityException) {
			self::assertFalse(QuestionVote::hasVoted(self::URI_ID, Contact::getPublicIdByUserId(self::UID)));
		}
	}

	public function testVoteQueuesOneDeliveryForAllChoices(): void
	{
		$this->createQuestion(true);
		$queued = $this->queuedDeliveries();

		QuestionVote::vote(self::URI_ID, self::UID, [2, 0], DI::l10n());

		self::assertSame($queued + 1, $this->queuedDeliveries());
		self::assertTrue(DBA::exists('workerqueue', ['command' => 'SendPollVote', 'parameter' => json_encode([self::UID, self::URI_ID, 2, 0]), 'done' => false]));
	}

	public function testVoteSchedulesTheNotificationAtTheEnd(): void
	{
		$this->createQuestion();

		QuestionVote::vote(self::URI_ID, self::UID, [1], DI::l10n());

		$jobs = DBA::selectToArray('workerqueue', ['next_try'], ['command' => 'UpdatePoll', 'parameter' => json_encode([self::URI_ID, true]), 'done' => false]);
		self::assertCount(1, $jobs);
		self::assertSame(Question::getByURIId(self::URI_ID)['end-time'], $jobs[0]['next_try']);
	}

	public function testEndedQuestionNotifiesTheVoter(): void
	{
		$this->createQuestion();
		QuestionVote::vote(self::URI_ID, self::UID, [1], DI::l10n());
		Question::update(self::URI_ID, ['end-time' => DateTimeFormat::utc('now - 1 minute')]);

		UpdatePoll::execute(self::URI_ID, true);

		$notifications = DBA::selectToArray('notification', ['uid'], ['type' => UserNotification::TYPE_POLL, 'target-uri-id' => self::URI_ID]);
		self::assertSame([self::UID], array_map(intval(...), array_column($notifications, 'uid')));
		self::assertSame(0, DBA::count('workerqueue', ['command' => 'Notifier', 'parameter' => json_encode([\Friendica\Protocol\Delivery::POST, self::URI_ID, self::UID]), 'done' => false]));
	}
}
