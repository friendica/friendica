<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Post\Category;
use Friendica\Model\Tag;
use Friendica\Test\FixtureTestCase;

class TagTest extends FixtureTestCase
{
	private const UID      = 1042;
	private const URI_ID   = 20001;
	private const CATEGORY = 'https://blog.example/?term_id=19';

	// Further threads of the fixture for the tag search
	private const SECOND_URI_ID = 20003;
	private const THIRD_URI_ID  = 20006;

	public function testFederatedCategoryIsSeparatedFromTagsAndPersonalCategories(): void
	{
		Tag::store(self::URI_ID, Tag::HASHTAG, 'Science');
		Tag::store(self::URI_ID, Tag::CATEGORY, 'Science', 'https://blog.example/Category?term_id=19');

		$item = ['uri-id' => self::URI_ID, 'body' => ''];
		$tags = Tag::populateFromItem($item);

		self::assertSame([['name' => 'Science', 'url' => 'https://blog.example/Category?term_id=19']], $tags['federated_categories']);
		self::assertCount(1, $tags['hashtags']);
		self::assertSame([Tag::HASHTAG], array_column(Tag::getByURIId(self::URI_ID), 'type'));
		self::assertSame([], Category::getArrayByURIId(self::URI_ID, 0));
	}

	public function testMentionDoesNotRenameFederatedCategory(): void
	{
		Tag::store(self::URI_ID, Tag::CATEGORY, 'Science', self::CATEGORY);
		$categoryId = DBA::selectFirst('tag', ['id'], ['url' => self::CATEGORY, 'name' => 'Science'])['id'];

		// A mention (or a to/cc id) whose href is the category id must not rename the shared tag row
		Tag::store(self::URI_ID, Tag::MENTION, 'Hacked', self::CATEGORY);

		self::assertSame('Science', DBA::selectFirst('tag', ['name'], ['id' => $categoryId])['name']);
	}

	public function testLongNameIsNotCutInsideOfACharacter(): void
	{
		Tag::store(self::URI_ID, Tag::CATEGORY, 'a' . str_repeat('ä', 60), 'https://blog.example/?term_id=20');

		self::assertSame('a' . str_repeat('ä', 47), Tag::getByURIId(self::URI_ID, [Tag::CATEGORY])[0]['name']);
	}

	public function testOnlyTransmittedRelationsAreReplaced(): void
	{
		Tag::storeCategoryRelations('Science', self::CATEGORY, [
			'exactMatch' => ['https://other.example/1', 'https://other.example/2'],
			'broader'    => ['https://blog.example/?term_id=1'],
		]);
		Tag::storeCategoryRelations('Science', self::CATEGORY, ['exactMatch' => ['https://other.example/2', 'https://other.example/3']]);

		self::assertSame(['https://other.example/2', 'https://other.example/3'], $this->getTargets('exactMatch'));
		self::assertSame(['https://blog.example/?term_id=1'], $this->getTargets('broader'));

		Tag::storeCategoryRelations('Science', self::CATEGORY, ['broader' => []]);

		self::assertSame([], $this->getTargets('broader'));
	}

	public function testTheSameTargetCanBeUsedByDifferentRelations(): void
	{
		$relations = ['exactMatch' => ['https://other.example/1'], 'closeMatch' => ['https://other.example/1', 'https://other.example/2']];

		Tag::storeCategoryRelations('Science', self::CATEGORY, $relations);
		Tag::storeCategoryRelations('Science', self::CATEGORY, $relations);

		self::assertSame(['https://other.example/1'], $this->getTargets('exactMatch'));
		self::assertSame(['https://other.example/1', 'https://other.example/2'], $this->getTargets('closeMatch'));
		self::assertSame(3, DBA::count('tag-relation'));
	}

	public function testOutdatedRelationsAreRemovedAfterRenaming(): void
	{
		Tag::storeCategoryRelations('Science', self::CATEGORY, ['broader' => ['https://blog.example/?term_id=1']]);
		Tag::storeCategoryRelations('Sciences', self::CATEGORY, ['broader' => ['https://blog.example/?term_id=2']]);

		self::assertSame(['https://blog.example/?term_id=2'], $this->getTargets('broader'));
	}

	public function testAllPostsWithTheTagAreReturnedNewestFirst(): void
	{
		$this->addSearchTag();

		self::assertSame([self::THIRD_URI_ID, self::SECOND_URI_ID, self::URI_ID], Tag::getURIIdListByTag('friendicatest', self::UID));
	}

	public function testOnlyPostsAfterTheFirstUriIdAreReturned(): void
	{
		$this->addSearchTag();

		self::assertSame([self::THIRD_URI_ID, self::SECOND_URI_ID], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, 0, self::URI_ID));
		self::assertSame([self::THIRD_URI_ID], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, 0, self::SECOND_URI_ID));
		self::assertSame([], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, 0, self::THIRD_URI_ID));
	}

	public function testFirstAndLastUriIdCanBeCombined(): void
	{
		$this->addSearchTag();

		self::assertSame([self::SECOND_URI_ID], Tag::getURIIdListByTag('friendicatest', self::UID, 0, 100, self::THIRD_URI_ID, self::URI_ID));
	}

	public function testOtherTagsAreNotReturned(): void
	{
		$this->addSearchTag();

		self::assertSame([], Tag::getURIIdListByTag('unknowntag', self::UID, 0, 100, 0, self::URI_ID));
	}

	private function addSearchTag(): void
	{
		// The threads 1, 3 and 6 of the fixture carry the tag
		DI::dba()->insert('tag', ['name' => 'friendicatest', 'url' => '', 'type' => 0]);
		$tagId = DI::dba()->lastInsertId();

		foreach ([self::URI_ID, self::SECOND_URI_ID, self::THIRD_URI_ID] as $uriId) {
			DI::dba()->insert('post-tag', ['uri-id' => $uriId, 'type' => Tag::HASHTAG, 'tid' => $tagId, 'cid' => 0]);
		}
	}

	private function getTargets(string $relation): array
	{
		$condition = ["`id` IN (SELECT `target-tid` FROM `tag-relation` WHERE `type` = ? AND `tid` IN (SELECT `id` FROM `tag` WHERE `url` = ?))", Tag::RELATIONS[$relation], self::CATEGORY];

		return array_column(DBA::selectToArray('tag', ['url'], $condition, ['order' => ['url']]), 'url');
	}
}
