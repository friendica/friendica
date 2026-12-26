<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\Unit\Factory\Api\Mastodon;

use Friendica\Database\Database;
use Friendica\Factory\Api\Mastodon\Account;
use Friendica\Factory\Api\Mastodon\Report;
use Friendica\Factory\Api\Mastodon\Status;
use Friendica\Moderation\Collection\Report\Posts;
use Friendica\Moderation\Collection\Report\Rules;
use Friendica\Moderation\Entity\Report as ReportEntity;
use Friendica\Moderation\Entity\Report\Post as ReportPost;
use Friendica\Moderation\Entity\Report\Rule as ReportRule;
use Friendica\Object\Api\Mastodon\Account as MstdnAccount;
use Friendica\Object\Api\Mastodon\Status as MstdnStatus;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;

class ReportTest extends TestCase
{
	public function testCreateFromReportEntityMapsFields(): void
	{
		$logger         = $this->createStub(LoggerInterface::class);
		$database       = $this->createMock(Database::class);
		$accountFactory = $this->createMock(Account::class);
		$statusFactory  = $this->createMock(Status::class);

		$factory = new Report($logger, $database, $accountFactory, $statusFactory);

		$created = new \DateTimeImmutable('2026-01-01 10:00:00', new \DateTimeZone('UTC'));
		$edited  = new \DateTimeImmutable('2026-01-02 10:00:00', new \DateTimeZone('UTC'));

		$report = new ReportEntity(
			reporterCid: 10,
			cid: 20,
			gsid: 30,
			created: $created,
			category: ReportEntity::CATEGORY_VIOLATION,
			reporterUid: 99,
			comment: 'Needs moderation',
			forward: true,
			posts: new Posts([
				new ReportPost(1001),
				new ReportPost(1002),
			]),
			rules: new Rules([
				new ReportRule(7, 'Be kind'),
			]),
			edited: $edited,
			status: ReportEntity::STATUS_CLOSED,
			id: 42,
		);

		$reporterAccount = $this->createMock(MstdnAccount::class);
		$reporterAccount->expects(self::once())->method('toArray')->willReturn(['id' => 'acc-10']);
		$targetAccount = $this->createMock(MstdnAccount::class);
		$targetAccount->expects(self::once())->method('toArray')->willReturn(['id' => 'acc-20']);

		$accountFactory->expects(self::exactly(2))->method('createFromContactId')->willReturnCallback(
			fn (int $contactId, int $uid): \PHPUnit\Framework\MockObject\MockObject => match ([$contactId, $uid]) {
				[10, 99] => $reporterAccount,
				[20, 99] => $targetAccount,
				default  => self::fail('Unexpected call'),
			},
		);

		$database->expects(self::exactly(2))->method('selectToArray')->willReturnCallback(
			fn (string $table, array $fields, array $condition): array => match ([$table, $fields, $condition]) {
				['report-post', ['uri-id'], ['rid' => 42]]          => [['uri-id' => 1001], ['uri-id' => 1002]],
				['report-rule', ['line-id', 'text'], ['rid' => 42]] => [['line-id' => 7, 'text' => 'Be kind']],
				default                                             => self::fail('Unexpected call'),
			},
		);

		$statusA = $this->createMock(MstdnStatus::class);
		$statusA->expects(self::once())->method('toArray')->willReturn(['id' => 'status-1001']);
		$statusB = $this->createMock(MstdnStatus::class);
		$statusB->expects(self::once())->method('toArray')->willReturn(['id' => 'status-1002']);

		$statusFactory->expects(self::exactly(2))->method('createFromUriId')->willReturnCallback(
			fn (int $uriId, int $uid): \PHPUnit\Framework\MockObject\MockObject => match ([$uriId, $uid]) {
				[1001, 99] => $statusA,
				[1002, 99] => $statusB,
				default    => self::fail('Unexpected call'),
			},
		);

		$result = $factory->createFromReportEntity($report)->toArray();

		self::assertSame('42', $result['id']);
		self::assertTrue($result['action_taken']);
		self::assertNotNull($result['action_taken_at']);
		self::assertSame('violation', $result['category']);
		self::assertSame('Needs moderation', $result['comment']);
		self::assertTrue($result['forwarded']);
		self::assertSame(['id' => 'acc-10'], $result['account']);
		self::assertSame(['id' => 'acc-20'], $result['target_account']);
		self::assertNull($result['assigned_account']);
		self::assertNull($result['action_taken_by_account']);
		self::assertSame([['id' => 'status-1001'], ['id' => 'status-1002']], $result['statuses']);
		self::assertSame([['line-id' => 7, 'text' => 'Be kind']], $result['rules']);
	}

	public function testCreateFromReportEntitySkipsBrokenDependencies(): void
	{
		$logger         = $this->createStub(LoggerInterface::class);
		$database       = $this->createMock(Database::class);
		$accountFactory = $this->createMock(Account::class);
		$statusFactory  = $this->createMock(Status::class);

		$factory = new Report($logger, $database, $accountFactory, $statusFactory);

		$created = new \DateTimeImmutable('2026-01-03 10:00:00', new \DateTimeZone('UTC'));

		$report = new ReportEntity(
			reporterCid: 11,
			cid: 21,
			gsid: 31,
			created: $created,
			category: ReportEntity::CATEGORY_OTHER,
			reporterUid: null,
			comment: '',
			forward: false,
			posts: new Posts([
				new ReportPost(2001),
			]),
			rules: new Rules([]),
			edited: null,
			status: ReportEntity::STATUS_OPEN,
			id: 43,
		);

		$contactLookups = [];
		$accountFactory->expects(self::exactly(2))->method('createFromContactId')->willReturnCallback(
			function (int $contactId, int $uid) use (&$contactLookups): never {
				$contactLookups[] = [$contactId, $uid];

				throw new \RuntimeException('missing');
			},
		);

		$database->expects(self::exactly(2))->method('selectToArray')->willReturnCallback(
			fn (string $table, array $fields, array $condition): array => match ([$table, $fields, $condition]) {
				['report-post', ['uri-id'], ['rid' => 43]]          => [['uri-id' => 2001]],
				['report-rule', ['line-id', 'text'], ['rid' => 43]] => [],
				default                                             => self::fail('Unexpected call'),
			},
		);

		$statusFactory->expects(self::once())->method('createFromUriId')->with(2001, 0)->willThrowException(new \RuntimeException('status failed'));

		$result = $factory->createFromReportEntity($report)->toArray();

		self::assertEqualsCanonicalizing([[11, 0], [21, 0]], $contactLookups);
		self::assertSame('43', $result['id']);
		self::assertFalse($result['action_taken']);
		self::assertNull($result['action_taken_at']);
		self::assertSame('other', $result['category']);
		self::assertFalse($result['forwarded']);
		self::assertNull($result['account']);
		self::assertNull($result['target_account']);
		self::assertSame([], $result['statuses']);
		self::assertSame([], $result['rules']);
	}
}
