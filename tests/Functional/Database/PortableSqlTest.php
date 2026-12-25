<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Database;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\PermissionSet\Circle;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Media\Photo;
use Friendica\Feature\Notification\Factory\Introduction;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use Friendica\Domain\Contact\Relation;

/**
 * Paging, defaults and string comparisons of hand written queries
 */
final class PortableSqlTest extends FixtureTestCase
{
	private const UID = 1042;

	public static function dataRelationLists(): array
	{
		return [
			'follows'   => ['listFollows', [9001, 9002, 9003]],
			'followers' => ['listFollowers', [9001, 9002, 9003]],
			'mutuals'   => ['listMutuals', [9001, 9002, 9003]],
			'all'       => ['listAll', [9001, 9002, 9003]],
		];
	}

	#[DataProvider('dataRelationLists')]
	public function testRelationListIsPaged(string $method, array $expected): void
	{
		$this->insertRelations();

		$all  = array_column(Relation::$method(9000, [], 0), 'id');
		$page = array_column(Relation::$method(9000, [], 2, 1), 'id');

		self::assertEqualsCanonicalizing($expected, $all);
		self::assertSame(array_slice($all, 1, 2), $page);
	}

	public function testCommonRelationListIsPaged(): void
	{
		$this->insertRelations();

		$all  = array_column(Relation::listCommon(9001, 9002, [], 0), 'id');
		$page = array_column(Relation::listCommon(9001, 9002, [], 5, 0), 'id');

		self::assertEquals([9000], $all);
		self::assertSame($all, $page);
		self::assertSame([], Relation::listCommon(9001, 9002, [], 5, 1));
	}

	public function testSuggestionsAreOrderedAndPaged(): void
	{
		$this->insertSuggestionRelations();

		self::assertEquals([9102, 9101, 9103], array_column(Relation::getSuggestions(self::UID, 0, 3), 'id'));
		self::assertEquals([9101, 9103], array_column(Relation::getSuggestions(self::UID, 1, 2), 'id'));
	}

	public function testCachedSuggestionsIgnoreFollowedContacts(): void
	{
		DBA::insert('account-suggestion', ['uri-id' => 20043, 'uid' => self::UID, 'level' => 1]);
		DBA::insert('account-suggestion', ['uri-id' => 20044, 'uid' => self::UID, 'level' => 1]);

		self::assertEquals([3043], array_column(Relation::getCachedSuggestions(self::UID), 'id'));
	}

	public function testBrowsablePhotosAreLimitedToTheNewestTen(): void
	{
		for ($i = 10; $i < 22; $i++) {
			DBA::insert('photo', [
				'uid'         => self::UID,
				'resource-id' => 'resource' . $i,
				'created'     => '2020-01-01 00:00:' . $i,
				'photo-type'  => Photo::DEFAULT,
				'data'        => '',
			]);
		}

		$photos = Photo::getBrowsablePhotosForUser(self::UID);

		self::assertCount(10, $photos);
		self::assertSame('resource21', $photos[0]['resource-id']);
	}

	public function testCircleExpansionIgnoresMailAccountWithoutServer(): void
	{
		DBA::insert('mailacct', ['uid' => self::UID, 'server' => '', 'pubmail' => true]);
		DBA::insert('contact', ['id' => 9100, 'uid' => self::UID, 'network' => Protocol::MAIL, 'rel' => Contact::FRIEND, 'pending' => false, 'blocked' => false]);

		self::assertNotContains(9100, array_map(intval(...), Circle::expand(self::UID, [Circle::MUTUALS])));

		DBA::update('mailacct', ['server' => 'imap.example.org'], ['uid' => self::UID]);

		self::assertContains(9100, array_map(intval(...), Circle::expand(self::UID, [Circle::MUTUALS])));
	}

	public function testIntroductionsArePaged(): void
	{
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', self::UID);
		foreach ([3043, 3044, 3045] as $cid) {
			DBA::insert('intro', ['uid' => self::UID, 'contact-id' => $cid, 'datetime' => DateTimeFormat::utcNow()]);
		}

		$factory = DI::getDice()->create(Introduction::class);

		self::assertCount(3, $factory->getList(true, 0, 10));
		self::assertCount(2, $factory->getList(true, 0, 2));
		self::assertCount(1, $factory->getList(true, 2, 2));
	}

	private function insertRelations(): void
	{
		foreach ([9000, 9001, 9002, 9003] as $id) {
			DBA::insert('contact', ['id' => $id, 'uid' => 0, 'name' => 'Contact ' . $id]);
		}

		foreach ([9001, 9002, 9003] as $id) {
			DBA::insert('contact-relation', ['cid' => 9000, 'relation-cid' => $id, 'follows' => true]);
			DBA::insert('contact-relation', ['cid' => $id, 'relation-cid' => 9000, 'follows' => true]);
		}
	}

	/**
	 * 9101 and 9102 are found by the first suggestion query, 9101 and 9103 by the second one.
	 */
	private function insertSuggestionRelations(): void
	{
		$lastItem = [9101 => '2030-01-01 00:00:00', 9102 => '2030-01-03 00:00:00', 9103 => '2030-01-02 00:00:00'];
		foreach ($lastItem as $id => $date) {
			DBA::insert('contact', [
				'id'        => $id,
				'uid'       => 0,
				'name'      => 'Contact ' . $id,
				'nurl'      => 'http://domain.tld/profile/contact' . $id,
				'network'   => Protocol::ACTIVITYPUB,
				'hidden'    => false,
				'last-item' => $date,
			]);
		}

		// The user interacted with 3043, who interacted with 9101 and 9102
		DBA::insert('contact-relation', ['cid' => 3043, 'relation-cid' => 3048]);
		DBA::insert('contact-relation', ['cid' => 9101, 'relation-cid' => 3043]);
		DBA::insert('contact-relation', ['cid' => 9102, 'relation-cid' => 3043]);

		// 3049 interacted with the user and with 9101 and 9103
		DBA::insert('contact-relation', ['cid' => 3048, 'relation-cid' => 3049]);
		DBA::insert('contact-relation', ['cid' => 9101, 'relation-cid' => 3049]);
		DBA::insert('contact-relation', ['cid' => 9103, 'relation-cid' => 3049]);
	}
}
