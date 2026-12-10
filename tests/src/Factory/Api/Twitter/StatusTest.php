<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Factory\Api\Twitter;

use Friendica\Base\Render\Renderer;
use Friendica\DI;
use Friendica\Delivery\Api\Factory\Friendica\Activities;
use Friendica\Delivery\Api\Factory\Twitter\Attachment;
use Friendica\Delivery\Api\Factory\Twitter\Hashtag;
use Friendica\Delivery\Api\Factory\Twitter\Media;
use Friendica\Delivery\Api\Factory\Twitter\Mention;
use Friendica\Delivery\Api\Factory\Twitter\Status;
use Friendica\Delivery\Api\Factory\Twitter\Url;
use Friendica\Test\ApiTestCase;
use Friendica\Test\FixtureTestCase;

class StatusTest extends FixtureTestCase
{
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

	/**
	 * Test the api_convert_item() function.
	 *
	 * @return void
	 */
	public function testApiConvertItem(): void
	{
		$status = $this->statusFactory
			->createFromItemId(1513, ApiTestCase::SELF_USER['uid'])
			->toArray();

		self::assertStringStartsWith('item_title', $status['text']);
		self::assertStringStartsWith('<h4>item_title</h4><p>perspiciatis impedit voluptatem', $status['friendica_html']);
	}

	/**
	 * Test the api_convert_item() function with an empty item body.
	 *
	 */
	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testApiConvertItemWithoutBody(): void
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

	/**
	 * Test the api_convert_item() function with the title in the body.
	 *
	 */
	#[\PHPUnit\Framework\Attributes\DoesNotPerformAssertions]
	public function testApiConvertItemWithTitleInBody(): void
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

	/**
	 * Test the api_get_entities() function.
	 *
	 * @return void
	 */
	public function testApiGetEntitiesWithIncludeEntities(): void
	{
		$status = $this->statusFactory
			->createFromItemId(1513, ApiTestCase::SELF_USER['uid'], true)
			->toArray();

		self::assertIsArray($status['entities']);
		self::assertIsArray($status['extended_entities']);
		self::assertIsArray($status['entities']['hashtags']);
		self::assertIsArray($status['entities']['media']);
		self::assertIsArray($status['entities']['urls']);
		self::assertIsArray($status['entities']['user_mentions']);
	}

	/**
	 * Test the api_format_items() function.
	 */
	public function testApiFormatItems(): void
	{
		// @todo: This call is needed for this test
		Renderer::registerTemplateEngine(\Friendica\Base\Render\FriendicaSmartyEngine::class);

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
