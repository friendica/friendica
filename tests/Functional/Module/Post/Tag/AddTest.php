<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module\Post\Tag;

use Friendica\Base\App\Arguments;
use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\DI;
use Friendica\Domain\Post\Tag;
use Friendica\Delivery\Module\Post\Tag\Add;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\FoundException;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\NullLogger;

final class AddTest extends FixtureTestCase
{
	private const UID     = 1042;
	private const POST_ID = 1501;
	private const URI_ID  = 20001;
	private const TAG     = 'addtest';

	public function testAddingTagClearsTheTagCloudAfterTheTagIsStored(): void
	{
		$storedTags = [];

		$cache = $this->createMock(ICanCache::class);
		$cache->expects(self::once())->method('delete')->with(Tag::TAG_CLOUD_CACHE_KEY . self::UID)
			->willReturnCallback(function () use (&$storedTags): bool {
				$storedTags = array_column(Tag::getByURIId(self::URI_ID, [Tag::HASHTAG]), 'name');
				return true;
			});

		try {
			$this->module($cache)->handleRequest((new ServerRequest('POST', DI::baseUrl() . '/post/' . self::POST_ID . '/tag/add'))->withParsedBody(['term' => self::TAG]));
			self::fail('Expected the event dispatcher to stop the module');
		} catch (FoundException) {
			// expected
		}

		self::assertContains(self::TAG, $storedTags);
	}

	private function module(ICanCache $cache): Add
	{
		$session = $this->createStub(IHandleUserSessions::class);
		$session->method('isAuthenticated')->willReturn(true);
		$session->method('getLocalUserId')->willReturn(self::UID);

		// The module ends with an exit(), the event before is the last chance to leave it
		$eventDispatcher = $this->createStub(EventDispatcherInterface::class);
		$eventDispatcher->method('dispatch')->willThrowException(new FoundException());

		$args = $this->createStub(Arguments::class);
		$args->method('getMethod')->willReturn('POST');
		$args->method('getQueryString')->willReturn('post/' . self::POST_ID . '/tag/add');

		return new Add($session, $eventDispatcher, DI::postUriGenerator(), $cache, DI::l10n(), DI::baseUrl(), $args, new NullLogger(), DI::profiler(), new Response(), [], ['item_id' => (string) self::POST_ID]);
	}
}
