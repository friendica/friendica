<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Post\Repository;

use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Repository\PollVote;
use Friendica\Test\FixtureTestCase;

final class PollVoteTest extends FixtureTestCase
{
	private PollVote $votes;

	protected function setUp(): void
	{
		parent::setUp();

		$this->votes = $this->dice->create(PollVote::class);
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
		self::assertFalse($this->votes->hasVoted($this->createUriId(), $this->createPublicContact()));
	}

	public function testInsertRecordsAVote(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue($this->votes->insert($uriId, 1, $authorId));
		self::assertTrue($this->votes->hasVoted($uriId, $authorId));
	}

	public function testInsertIgnoresDuplicates(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue($this->votes->insert($uriId, 1, $authorId));
		self::assertFalse($this->votes->insert($uriId, 1, $authorId));
		self::assertSame(1, DBA::count('post-question-vote', ['uri-id' => $uriId, 'author-id' => $authorId]));
	}

	public function testInsertAllowsSeveralOptionsPerVoter(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue($this->votes->insert($uriId, 1, $authorId));
		self::assertTrue($this->votes->insert($uriId, 2, $authorId));
		self::assertSame(2, DBA::count('post-question-vote', ['uri-id' => $uriId, 'author-id' => $authorId]));
	}

	public function testLocalAndRemoteVotersAreStoredSideBySide(): void
	{
		$uriId  = $this->createUriId();
		$local  = $this->createPublicContact('https://friendica.local');
		$remote = $this->createPublicContact('https://mastodon.example');

		self::assertTrue($this->votes->insert($uriId, 0, $local));
		self::assertTrue($this->votes->insert($uriId, 0, $remote));
		self::assertSame(2, DBA::count('post-question-vote', ['uri-id' => $uriId, 'id' => 0]));
	}

	public function testHasVotedIsScopedToTheQuestion(): void
	{
		$uriIdA   = $this->createUriId();
		$uriIdB   = $this->createUriId();
		$authorId = $this->createPublicContact();

		$this->votes->insert($uriIdA, 1, $authorId);

		self::assertTrue($this->votes->hasVoted($uriIdA, $authorId));
		self::assertFalse($this->votes->hasVoted($uriIdB, $authorId));
	}

	public function testDeleteRemovesOnlyTheGivenOption(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		$this->votes->insert($uriId, 1, $authorId);
		$this->votes->insert($uriId, 2, $authorId);
		$this->votes->delete($uriId, 1, $authorId);

		self::assertSame(1, DBA::count('post-question-vote', ['uri-id' => $uriId, 'author-id' => $authorId]));
		self::assertTrue($this->votes->hasVoted($uriId, $authorId));
	}

	public function testDeleteByUriIdRemovesAllVotesOfTheQuestion(): void
	{
		$uriIdA   = $this->createUriId();
		$uriIdB   = $this->createUriId();
		$authorId = $this->createPublicContact();

		$this->votes->insert($uriIdA, 0, $authorId);
		$this->votes->insert($uriIdA, 1, $this->createPublicContact());
		$this->votes->insert($uriIdB, 0, $authorId);
		$this->votes->deleteByUriId($uriIdA);

		self::assertSame(0, DBA::count('post-question-vote', ['uri-id' => $uriIdA]));
		self::assertTrue($this->votes->hasVoted($uriIdB, $authorId));
	}

	public function testInsertFirstVotesStoresAllChoices(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue($this->votes->insertFirstVotes($uriId, $authorId, [2, 0]));
		self::assertSame([0, 2], $this->votes->getChoices($uriId, $authorId));
	}

	public function testInsertFirstVotesRejectsASecondVote(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();
		$this->votes->insertFirstVotes($uriId, $authorId, [0]);

		self::assertFalse($this->votes->insertFirstVotes($uriId, $authorId, [1]));
		self::assertSame([0], $this->votes->getChoices($uriId, $authorId));
	}

	public function testInsertFirstVotesStoresNothingOnADuplicateChoice(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertFalse($this->votes->insertFirstVotes($uriId, $authorId, [1, 1]));
		self::assertFalse($this->votes->hasVoted($uriId, $authorId));
	}

	public function testExistsChecksTheOption(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();
		$this->votes->insert($uriId, 1, $authorId);

		self::assertTrue($this->votes->exists($uriId, 1, $authorId));
		self::assertFalse($this->votes->exists($uriId, 2, $authorId));
	}

	public function testHasVotes(): void
	{
		$uriId = $this->createUriId();
		self::assertFalse($this->votes->hasVotes($uriId));

		$this->votes->insert($uriId, 0, $this->createPublicContact());
		self::assertTrue($this->votes->hasVotes($uriId));
	}

	public function testGetLocalVoterUidsListsEachLocalUserOnce(): void
	{
		$uriId = $this->createUriId();
		$local = Contact::getPublicIdByUserId(1042);
		$this->votes->insert($uriId, 0, $local);
		$this->votes->insert($uriId, 1, $local);
		$this->votes->insert($uriId, 1, $this->createPublicContact('https://mastodon.example'));

		self::assertSame([1042], $this->votes->getLocalVoterUids($uriId));
	}

	public function testCountsPerChoiceAndVoters(): void
	{
		$uriId = $this->createUriId();
		$alice = $this->createPublicContact();
		$bob   = $this->createPublicContact('https://mastodon.example');
		$this->votes->insert($uriId, 0, $alice);
		$this->votes->insert($uriId, 2, $alice);
		$this->votes->insert($uriId, 2, $bob);

		self::assertSame([0 => 1, 2 => 2], $this->votes->countVotesPerChoice($uriId));
		self::assertSame(2, $this->votes->countVoters($uriId));
	}
}
