<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Contact\FriendSuggest\Repository;

use Friendica\Contact\FriendSuggest\Collection\FriendSuggests;
use Friendica\Contact\FriendSuggest\Entity\FriendSuggest as FriendSuggestEntity;
use Friendica\Contact\FriendSuggest\Exception\FriendSuggestNotFoundException;
use Friendica\Contact\FriendSuggest\Exception\FriendSuggestPersistenceException;
use Friendica\Contact\FriendSuggest\Factory\FriendSuggest as FriendSuggestFactory;
use Friendica\Contact\FriendSuggest\Repository\FriendSuggest;
use Friendica\Database\Database;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class FriendSuggestRepositoryTest extends TestCase
{
	private function suggestion(): FriendSuggests
	{
		return new FriendSuggests([
			new FriendSuggestEntity(12, 13, 'test', 'https://friendica.local/profile/test', '', '', '', new \DateTime('2021-10-12 12:23:00', new \DateTimeZone('UTC')), 666),
		]);
	}

	private function repository(Database $database): FriendSuggest
	{
		return new FriendSuggest($database, new NullLogger(), new FriendSuggestFactory(new NullLogger()));
	}

	public function testDeleteReturnsTrueOnSuccess(): void
	{
		$database = $this->createMock(Database::class);
		$database->method('delete')->with('fsuggest', ['id' => [666]])->willReturn(true);

		self::assertTrue($this->repository($database)->delete($this->suggestion()));
	}

	public function testDeleteReturnsFalseWhenStorageDoesNotConfirmDeletion(): void
	{
		$database = $this->createMock(Database::class);
		$database->method('delete')->willReturn(false);

		self::assertFalse($this->repository($database)->delete($this->suggestion()));
	}

	public function testDeleteStorageFailureIsPersistenceErrorNotNotFound(): void
	{
		$database = $this->createMock(Database::class);
		$database->method('delete')->willThrowException(new \RuntimeException('storage unavailable'));

		try {
			$this->repository($database)->delete($this->suggestion());
			self::fail('Expected a persistence exception');
		} catch (FriendSuggestNotFoundException) {
			self::fail('A storage failure must not be reported as not found');
		} catch (FriendSuggestPersistenceException $exception) {
			self::assertSame('storage unavailable', $exception->getPrevious()?->getMessage());
		}
	}
}
