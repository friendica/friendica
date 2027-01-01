<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Worker;

use Friendica\Database\DBA;
use Friendica\Model\Tag;
use Friendica\Test\FixtureTestCase;
use Friendica\Worker\RemoveUnusedTags;

class RemoveUnusedTagsTest extends FixtureTestCase
{
	private const URI_ID   = 20001;
	private const CATEGORY = 'https://blog.example/?term_id=19';

	public function testRelationsAreKeptAsLongAsTheCategoryIsUsed(): void
	{
		$other = 'https://blog.example/?term_id=20';

		// Categories that point to each other must not keep themselves in use
		Tag::store(self::URI_ID, Tag::CATEGORY, 'Science', self::CATEGORY);
		Tag::storeCategoryRelations('Science', self::CATEGORY, ['closeMatch' => [$other]]);
		Tag::storeCategoryRelations('', $other, ['closeMatch' => [self::CATEGORY]]);

		RemoveUnusedTags::execute();

		self::assertSame([$other], $this->getTargets('closeMatch'));

		DBA::delete('post-tag', ['uri-id' => self::URI_ID, 'type' => Tag::CATEGORY]);
		RemoveUnusedTags::execute();

		self::assertSame(0, DBA::count('tag-relation'));
		self::assertFalse(DBA::exists('tag', ['url' => [self::CATEGORY, $other]]));
	}

	private function getTargets(string $relation): array
	{
		$condition = ["`id` IN (SELECT `target-tid` FROM `tag-relation` WHERE `type` = ? AND `tid` IN (SELECT `id` FROM `tag` WHERE `url` = ?))", Tag::RELATIONS[$relation], self::CATEGORY];

		return array_column(DBA::selectToArray('tag', ['url'], $condition, ['order' => ['url']]), 'url');
	}
}
