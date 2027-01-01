<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Factory\Api\Twitter;

use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Factory\Api\Friendica\Activities;
use Friendica\Factory\Api\Twitter\Attachment;
use Friendica\Factory\Api\Twitter\Hashtag;
use Friendica\Factory\Api\Twitter\Media;
use Friendica\Factory\Api\Twitter\Mention;
use Friendica\Factory\Api\Twitter\Status;
use Friendica\Factory\Api\Twitter\Url;
use Friendica\Test\ApiTestCase;
use Friendica\Test\FixtureTestCase;

class StatusTest extends FixtureTestCase
{
	// Item of the fixture with a title and a body
	private const ITEM_ID = 1513;

	protected $statusFactory;

	protected function setUp(): void
	{
		parent::setUp();

		$this->statusFactory = new Status(
			DI::logger(),
			DI::twitterUser(),
			new Hashtag(DI::logger()),
			new Media(DI::logger()),
			new Url(DI::logger()),
			new Mention(DI::logger()),
			new Activities(DI::logger(), DI::twitterUser()),
			new Attachment(DI::logger()),
			DI::contentItem(),
		);
	}

	public function testCreateFromItemId(): void
	{
		$status = $this->statusFactory
			->createFromItemId(self::ITEM_ID, ApiTestCase::SELF_USER['uid'])
			->toArray();

		self::assertStringStartsWith('item_title', $status['text']);
		self::assertStringStartsWith('<h4>item_title</h4><p>perspiciatis impedit voluptatem', $status['friendica_html']);
	}

	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testCreateFromItemIdWithoutBody(): void
	{
		self::markTestIncomplete('Needs a dataset first');

		/*
		$result = api_convert_item(
			[
				'network' => 'feed',
				'title'   => 'item_title',
				'uri-id'  => -1,
				'body'    => '',
				'plink'   => 'item_plink'
			]
		);
		self::assertEquals("item_title", $result['text']);
		self::assertEquals('<h4>item_title</h4><br>item_plink', $result['html']);
		*/
	}

	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testCreateFromItemIdWithTitleInBody(): void
	{
		self::markTestIncomplete('Needs a dataset first');

		/*
		$result = api_convert_item(
			[
				'title'  => 'item_title',
				'body'   => 'item_title item_body',
				'uri-id' => 20001,
			]
		);
		self::assertEquals('item_title item_body', $result['text']);
		self::assertEquals('<h4>item_title</h4><br>item_title item_body', $result['html']);
		*/
	}

	public function testCreateFromItemIdWithEntities(): void
	{
		$status = $this->statusFactory
			->createFromItemId(self::ITEM_ID, ApiTestCase::SELF_USER['uid'], true)
			->toArray();

		self::assertIsArray($status['entities']);
		self::assertIsArray($status['extended_entities']);
		self::assertIsArray($status['entities']['hashtags']);
		self::assertIsArray($status['entities']['media']);
		self::assertIsArray($status['entities']['urls']);
		self::assertIsArray($status['entities']['user_mentions']);
	}

	public function testCreateFromUriId(): void
	{
		// @todo: This call is needed for this test
		Renderer::registerTemplateEngine(\Friendica\Render\FriendicaSmartyEngine::class);

		$posts = DI::dba()->selectToArray('post-view', ['uri-id']);
		foreach ($posts as $item) {
			$status = $this->statusFactory
				->createFromUriId($item['uri-id'], ApiTestCase::SELF_USER['uid'])
				->toArray();

			self::assertIsInt($status['id']);
			self::assertIsString($status['text']);
		}
	}
}
