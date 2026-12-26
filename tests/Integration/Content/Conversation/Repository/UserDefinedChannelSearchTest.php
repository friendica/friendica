<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content\Conversation\Repository;

use Friendica\Content\Conversation\Entity\UserDefinedChannel as UserDefinedChannelEntity;
use Friendica\Content\Conversation\Factory\UserDefinedChannel as UserDefinedChannelFactory;
use Friendica\Content\Conversation\Repository\UserDefinedChannel;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class UserDefinedChannelSearchTest extends FixtureTestCase
{
	private const UID = 1042;

	private UserDefinedChannel $channels;

	protected function setUp(): void
	{
		parent::setUp();

		$this->channels = $this->dice->create(UserDefinedChannel::class);
	}

	/**
	 * @param array<string, int|string> $fields
	 */
	private function createChannel(array $fields): UserDefinedChannelEntity
	{
		return $this->dice->create(UserDefinedChannelFactory::class)
			->createFromTableRow($fields + ['uid' => self::UID, 'label' => 'Search', 'languages' => [], 'publish' => false]);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function dataSearchTerms(): array
	{
		return [
			'no terms'            => [''],
			'required and hidden' => ['+friendica -spam'],
			'group and phrase'    => ['+(friendica "open source") from:admin@friendica.local'],
		];
	}

	/**
	 * The test database throws on a syntax error, so only valid terms can be tested
	 */
	#[DataProvider('dataSearchTerms')]
	public function testChannelWithValidSearchTermsIsValid(string $terms): void
	{
		self::assertTrue($this->channels->save($this->createChannel(['full-text-search' => $terms]))->valid);
	}

	public function testConditionCombinesTheSearchWithOtherFilters(): void
	{
		$channel = $this->createChannel(['full-text-search' => 'friendica', 'exclude-tags' => 'spam', 'min-size' => 10]);

		$condition = $this->channels->getCondition($channel, self::UID);

		self::assertSame('MATCH (`searchtext`) AGAINST (? IN BOOLEAN MODE) AND `size` >= ?', $condition[0]);
		self::assertStringStartsWith('+(friendica) -"tag_spam"', $condition[1]);
		self::assertSame(10, $condition[2]);
	}
}
