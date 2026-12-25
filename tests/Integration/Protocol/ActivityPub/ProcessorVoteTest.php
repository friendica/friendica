<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ActivityPub;

use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\ItemURI;
use Friendica\Delivery\Api\Factory\Mastodon\Notification as MstdnNotificationFactory;
use Friendica\Domain\Post\Post;
use Friendica\Feature\Poll\Question;
use Friendica\Feature\Poll\QuestionOption;
use Friendica\Feature\Notification\UserNotification;
use Friendica\Delivery\Api\Object\Mastodon\Notification as MstdnNotification;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Delivery\Protocol\ActivityPub\Receiver;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;
use Friendica\Delivery\Protocol\Delivery;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Strings;
use Friendica\Delivery\Worker\UpdatePoll;
use Friendica\Domain\Contact\UserContact;

class ProcessorVoteTest extends FixtureTestCase
{
	// Post 20001 of the fixture is a local post of user 1042
	private const URI_ID = 20001;
	private const URI    = 'https://friendica.local/objects/1';
	private const UID    = 1042;

	private function createQuestion(bool $multiple = false, string $endTime = '', bool $hideTotals = false): void
	{
		DBA::update('post', ['post-type' => Item::PT_POLL], ['uri-id' => self::URI_ID]);
		DBA::update('post-user', ['post-type' => Item::PT_POLL], ['uri-id' => self::URI_ID]);
		$editing = DI::pollEditing();
		$editing->create(self::URI_ID, $editing->validate(['Tacos', 'Pizza', 'Sushi'], 3600, $multiple, $hideTotals));
		if ($endTime) {
			Question::update(self::URI_ID, ['end-time' => $endTime]);
		}
	}

	private function createContact(array $fields = []): string
	{
		$url = 'https://mastodon.example/users/' . uniqid();
		DBA::insert('contact', array_merge(['uid' => 0, 'url' => $url, 'nurl' => Strings::normaliseLink($url), 'uri-id' => ItemURI::getIdByURI($url), 'network' => 'apub', 'blocked' => false], $fields));
		return $url;
	}

	private function vote(string $actor, string $name, array $fields = []): array
	{
		return array_merge([
			'id'          => $actor . '/votes/' . uniqid(),
			'object_type' => 'as:Note',
			'reply-to-id' => self::URI,
			'name'        => $name,
			'content'     => null,
			'attachments' => [],
			'author'      => $actor,
			'actor'       => $actor,
		], $fields);
	}

	private function replies(): array
	{
		return array_map(intval(...), array_column(QuestionOption::getByURIId(self::URI_ID), 'replies'));
	}

	private function voters(): int
	{
		return (int) Question::getByURIId(self::URI_ID)['voters'];
	}

	public function testVoteIsDetected(): void
	{
		$this->createQuestion();

		self::assertTrue(Processor::isVote($this->vote($this->createContact(), 'Pizza')));
	}

	public static function dataNoVote(): array
	{
		return [
			'reply with content'   => ['Pizza', ['content' => '<p>I like Pizza</p>']],
			'reply with media'     => ['Pizza', ['attachments' => [['url' => 'https://mastodon.example/image.png']]]],
			'unknown option'       => ['Burger', []],
			'option in other case' => ['pizza', []],
			'forged author'        => ['Pizza', ['author' => 'https://mastodon.example/users/someone-else']],
			'article'              => ['Pizza', ['object_type' => 'as:Article']],
			'reply to other post'  => ['Pizza', ['reply-to-id' => '2']],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataNoVote')]
	public function testRegularRepliesAreNoVotes(string $name, array $fields): void
	{
		$this->createQuestion();

		self::assertFalse(Processor::isVote($this->vote($this->createContact(), $name, $fields)));
	}

	public function testRepliesToPostsWithoutQuestionAreNoVotes(): void
	{
		self::assertFalse(Processor::isVote($this->vote($this->createContact(), 'Pizza')));
	}

	public function testVoteIsCounted(): void
	{
		$this->createQuestion();

		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));
		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));
		Processor::storeVote($this->vote($this->createContact(), 'Sushi'));

		self::assertSame([0, 2, 1], $this->replies());
		self::assertSame(3, $this->voters());
	}

	public function testSecondVoteOnSingleChoiceIsIgnored(): void
	{
		$this->createQuestion();
		$actor = $this->createContact();

		Processor::storeVote($this->vote($actor, 'Pizza'));
		Processor::storeVote($this->vote($actor, 'Sushi'));

		self::assertSame([0, 1, 0], $this->replies());
	}

	public function testSeveralVotesOnMultipleChoiceAreCounted(): void
	{
		$this->createQuestion(true);
		$actor = $this->createContact();

		Processor::storeVote($this->vote($actor, 'Pizza'));
		Processor::storeVote($this->vote($actor, 'Sushi'));
		Processor::storeVote($this->vote($actor, 'Sushi'));

		self::assertSame([0, 1, 1], $this->replies());
		self::assertSame(1, $this->voters());
	}

	public function testVoteAfterTheEndIsIgnored(): void
	{
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 minute'));

		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));

		self::assertSame([0, 0, 0], $this->replies());
	}

	public function testVoteOfBlockedContactIsIgnored(): void
	{
		$this->createQuestion();

		Processor::storeVote($this->vote($this->createContact(['blocked' => true]), 'Pizza'));

		self::assertSame([0, 0, 0], $this->replies());
	}

	public function testLocalVoteOnLocalQuestionIsCountedDirectly(): void
	{
		$this->createQuestion();

		foreach (['post', 'post-user', 'post-thread', 'post-thread-user'] as $table) {
			DBA::update($table, ['author-id' => 3043], ['uri-id' => self::URI_ID]);
		}

		$queued = DBA::count('workerqueue', ['command' => 'SendPollVote', 'done' => false]);

		DI::pollVoting()->vote(self::URI_ID, self::UID, [2]);

		self::assertSame([0, 0, 1], $this->replies());
		self::assertSame($queued, DBA::count('workerqueue', ['command' => 'SendPollVote', 'done' => false]));
	}

	public function testCreateActivityWithVoteIsRoutedAsVote(): void
	{
		$this->createQuestion();
		$vote = $this->vote($this->createContact(), 'Pizza');

		self::assertTrue(Receiver::routeActivities($vote, 'as:Create', true));

		self::assertSame([0, 1, 0], $this->replies());
		self::assertFalse(Post::exists(['uri' => $vote['id']]));
	}

	private function queued(string $command, array $parameters): array
	{
		return DBA::selectToArray('workerqueue', ['next_try'], ['command' => $command, 'parameter' => json_encode($parameters), 'done' => false]);
	}

	public function testCreatingAQuestionSchedulesTheClosing(): void
	{
		$this->createQuestion();

		$endTime = Question::getByURIId(self::URI_ID)['end-time'];
		$jobs    = $this->queued('UpdatePoll', [self::URI_ID, $endTime]);
		self::assertCount(1, $jobs);
		self::assertSame($endTime, $jobs[0]['next_try']);
	}

	public function testVotesScheduleOneUpdate(): void
	{
		$this->createQuestion();

		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));
		Processor::storeVote($this->vote($this->createContact(), 'Sushi'));
		Processor::storeVote($this->vote($this->createContact(), 'Tacos'));

		self::assertCount(1, $this->queued('UpdatePoll', [self::URI_ID]));
	}

	public function testUpdatePollQueuesTheDelivery(): void
	{
		$this->createQuestion();

		UpdatePoll::execute(self::URI_ID);

		self::assertCount(1, $this->queued('Notifier', [Delivery::POST, self::URI_ID, self::UID]));
	}

	private function typeOfItem(): string
	{
		$item   = Post::selectFirst(Item::DELIVER_FIELDLIST, ['uri-id' => self::URI_ID, 'origin' => true]);
		$method = new \ReflectionMethod(Transmitter::class, 'getTypeOfItem');
		return $method->invoke(null, $item);
	}

	public function testQuestionIsCreatedUntilItGetsVotes(): void
	{
		DBA::update('post-user', ['created' => '2026-01-01 00:00:00', 'edited' => '2026-01-01 00:00:00'], ['uri-id' => self::URI_ID]);
		$this->createQuestion();

		self::assertSame('Create', $this->typeOfItem());

		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));

		self::assertSame('Update', $this->typeOfItem());
	}

	public function testEndedQuestionIsUpdated(): void
	{
		DBA::update('post-user', ['created' => '2026-01-01 00:00:00', 'edited' => '2026-01-01 00:00:00'], ['uri-id' => self::URI_ID]);
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 minute'));

		self::assertSame('Update', $this->typeOfItem());
	}

	/**
	 * Run the closing job of the poll at its current end time
	 */
	private function closePoll(): void
	{
		UpdatePoll::execute(self::URI_ID, Question::getByURIId(self::URI_ID)['end-time']);
	}

	private function pollNotifications(): array
	{
		return DBA::selectToArray('notification', [], ['type' => UserNotification::TYPE_POLL, 'target-uri-id' => self::URI_ID]);
	}

	public function testEndedQuestionNotifiesTheAuthor(): void
	{
		$this->createQuestion();
		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));
		Question::update(self::URI_ID, ['end-time' => DateTimeFormat::utc('now - 1 minute')]);

		$this->closePoll();

		$notifications = $this->pollNotifications();
		self::assertCount(1, $notifications);
		self::assertSame(self::UID, (int) $notifications[0]['uid']);
		self::assertSame((int) Post::selectFirst(['author-id'], ['uri-id' => self::URI_ID])['author-id'], (int) $notifications[0]['actor-id']);
		self::assertCount(1, $this->queued('Notifier', [Delivery::POST, self::URI_ID, self::UID]));
	}

	public function testEndedQuestionNotifiesOnlyOnce(): void
	{
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 minute'));

		$this->closePoll();
		$this->closePoll();

		self::assertCount(1, $this->pollNotifications());
	}

	public function testClosingJobOfAChangedEndTimeDoesNotNotify(): void
	{
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 minute'));

		UpdatePoll::execute(self::URI_ID, DateTimeFormat::utc('now - 1 hour'));

		self::assertCount(0, $this->pollNotifications());
	}

	public function testOpenQuestionDoesNotNotify(): void
	{
		$this->createQuestion();

		$this->closePoll();

		self::assertCount(0, $this->pollNotifications());
	}

	public function testPollNotificationHasTheMastodonPollType(): void
	{
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 minute'));

		$this->closePoll();

		$notification = DI::notificationFactory()->createFromTableRow($this->pollNotifications()[0]);
		self::assertSame(MstdnNotification::TYPE_POLL, MstdnNotificationFactory::getType($notification));
	}

	public function testPollNotificationTellsTheAuthorTheirPollEnded(): void
	{
		$this->createQuestion(false, DateTimeFormat::utc('now - 1 minute'));

		$this->closePoll();

		$notification = DI::notificationFactory()->createFromTableRow($this->pollNotifications()[0]);
		$message      = DI::notificationFactory()->getMessageFromNotification($notification);
		self::assertStringStartsWith('Your poll ', $message['plain']);
		self::assertStringEndsWith(' has ended', $message['plain']);
	}

	public function testHiddenCountsAreNotTransmittedBeforeTheEnd(): void
	{
		$this->createQuestion(false, '', true);

		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));

		self::assertSame([0, 1, 0], $this->replies());
		self::assertCount(0, $this->queued('UpdatePoll', [self::URI_ID]));
	}

	private function createVoter(): string
	{
		$voter = $this->createContact();
		DBA::insert('apcontact', [
			'url'     => $voter,
			'uri-id'  => ItemURI::getIdByURI($voter),
			'type'    => 'Person',
			'inbox'   => $voter . '/inbox',
			'pubkey'  => 'key',
			'updated' => DateTimeFormat::utcNow(),
		]);
		return $voter;
	}

	/**
	 * Restrict the poll to the given public contacts
	 */
	private function restrictQuestion(array $contactIds): void
	{
		$allow = implode('', array_map(fn (int $cid): string => '<' . $cid . '>', $contactIds));
		$psid  = DI::permissionSet()->selectOrCreate(DI::permissionSetFactory()->createFromString(self::UID, $allow))->id;
		DBA::update('post-user', ['private' => Item::PRIVATE, 'psid' => $psid], ['uri-id' => self::URI_ID, 'uid' => self::UID]);
	}

	private function voterInboxes(): array
	{
		return Transmitter::addPollVoterInboxes(Post::selectFirst(Item::DELIVER_FIELDLIST, ['uri-id' => self::URI_ID, 'origin' => true]));
	}

	public function testRemoteVotersGetTheUpdate(): void
	{
		$this->createQuestion();
		$voter = $this->createVoter();
		Processor::storeVote($this->vote($voter, 'Pizza'));

		self::assertArrayHasKey($voter . '/inbox', $this->voterInboxes());
	}

	public function testBlockedVotersDontGetTheUpdate(): void
	{
		$this->createQuestion();
		$voter = $this->createVoter();
		Processor::storeVote($this->vote($voter, 'Pizza'));

		UserContact::setBlocked(Contact::getIdForURL($voter, 0, false), self::UID, true, true);

		self::assertArrayNotHasKey($voter . '/inbox', $this->voterInboxes());
	}

	public function testVotersRemovedFromTheAudienceDontGetTheUpdate(): void
	{
		$this->createQuestion();
		$voter  = $this->createVoter();
		$other  = $this->createVoter();
		$voters = [Contact::getIdForURL($voter, 0, false), Contact::getIdForURL($other, 0, false)];
		$this->restrictQuestion($voters);
		Processor::storeVote($this->vote($voter, 'Pizza'));
		Processor::storeVote($this->vote($other, 'Sushi'));

		$this->restrictQuestion([$voters[1]]);

		$inboxes = $this->voterInboxes();
		self::assertArrayNotHasKey($voter . '/inbox', $inboxes);
		self::assertArrayHasKey($other . '/inbox', $inboxes);
	}

	public function testVoteOfContactOutsideTheAudienceIsIgnored(): void
	{
		$this->createQuestion();
		$addressed = $this->createContact();
		$this->restrictQuestion([Contact::getIdForURL($addressed, 0, false)]);

		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));
		Processor::storeVote($this->vote($addressed, 'Sushi'));

		self::assertSame([0, 0, 1], $this->replies());
	}

	public function testVoteOfAGroupMemberIsCounted(): void
	{
		$this->createQuestion();
		$group = $this->createContact(['uid' => self::UID, 'contact-type' => Contact::TYPE_COMMUNITY]);
		$this->restrictQuestion([Contact::getIdForURL($group, self::UID, false)]);
		$member = $this->createVoter();

		Processor::storeVote($this->vote($member, 'Pizza'));

		self::assertSame([0, 1, 0], $this->replies());

		// The group distributes the counts to its members
		self::assertArrayNotHasKey($member . '/inbox', $this->voterInboxes());
	}

	public function testVoteOfABlockedGroupMemberIsIgnored(): void
	{
		$this->createQuestion();
		$group = $this->createContact(['uid' => self::UID, 'contact-type' => Contact::TYPE_COMMUNITY]);
		$this->restrictQuestion([Contact::getIdForURL($group, self::UID, false)]);
		$member = $this->createContact(['blocked' => true]);

		Processor::storeVote($this->vote($member, 'Pizza'));

		self::assertSame([0, 0, 0], $this->replies());
	}

	public function testVoteOfContactBlockedByTheAuthorIsIgnored(): void
	{
		$this->createQuestion();
		$voter = $this->createContact();
		UserContact::setBlocked(Contact::getIdForURL($voter, 0, false), self::UID, true, true);

		Processor::storeVote($this->vote($voter, 'Pizza'));

		self::assertSame([0, 0, 0], $this->replies());
	}

	public function testCommentsAreNotSentToTheVoters(): void
	{
		$this->createQuestion();
		Processor::storeVote($this->vote($this->createContact(), 'Pizza'));

		$item = Post::selectFirst(Item::DELIVER_FIELDLIST, ['uri-id' => self::URI_ID, 'origin' => true]);

		self::assertSame([], Transmitter::addPollVoterInboxes(array_merge($item, ['gravity' => Item::GRAVITY_COMMENT])));
	}
}
