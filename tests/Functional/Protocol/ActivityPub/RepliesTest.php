<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\ItemURI;
use Friendica\Model\Post;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

class RepliesTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// IP hosts: the HTTP client drops unresolvable host names before the mock handler.
	private const REPLIES = 'https://192.0.2.20/posts/1/replies';

	private const REPLY = 'https://192.0.2.20/posts/2';

	private const REPLY_AUTHOR = 'https://192.0.2.20/users/bob';

	private const POST_ID = 20001;

	/** @var string[] */
	private array $requests = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();
		DI::config()->set('system', 'block_private_addresses', false);

		// MEMORY table, the rollback after a test doesn't cover it
		DBA::delete('fetched-activity', ['object-id' => [self::REPLIES, self::REPLY]]);
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	/**
	 * Serves a collection with the embedded entry, everything else is answered with 404
	 *
	 * @param array<string, mixed> $entry
	 */
	private function fetchReplies(array $entry): void
	{
		$context    = ['@context' => 'https://www.w3.org/ns/activitystreams'];
		$collection = $context + ['id' => self::REPLIES, 'type' => 'Collection', 'items' => [$context + $entry]];

		$this->requests = [];
		$this->httpRequestHandler->setHandler(function (RequestInterface $request) use ($collection): PromiseInterface {
			$url              = (string) $request->getUri();
			$this->requests[] = $url;

			return Create::promiseFor($url === self::REPLIES
				? new Response(200, ['Content-Type' => 'application/activity+json'], json_encode($collection))
				: new Response(404));
		});

		DBA::update('post', ['replies-id' => ItemURI::getIdByURI(self::REPLIES)], ['uri-id' => self::POST_ID]);
		DBA::update('post-user', ['replies-id' => ItemURI::getIdByURI(self::REPLIES)], ['uri-id' => self::POST_ID]);

		Processor::fetchRepliesByUriId(self::POST_ID, ['id' => self::REPLIES, 'author' => self::REPLY_AUTHOR]);
	}

	public function testEmbeddedActivityOfAnotherActorIsNotProcessed(): void
	{
		$post = Post::selectFirstPost(['uri', 'owner-link'], ['uri-id' => self::POST_ID]);

		$this->fetchReplies([
			'id'           => self::REPLY,
			'type'         => 'Delete',
			'actor'        => $post['owner-link'],
			'attributedTo' => $post['owner-link'],
			'to'           => ['https://www.w3.org/ns/activitystreams#Public'],
			'object'       => $post['uri'],
		]);

		self::assertContains(self::REPLIES, $this->requests);
		self::assertFalse(DBA::exists('post-user', ['uri-id' => self::POST_ID, 'deleted' => true]));
	}

	public function testEmbeddedReplyIsFetchedFromItsAddress(): void
	{
		$this->fetchReplies([
			'id'           => self::REPLY,
			'type'         => 'Note',
			'attributedTo' => self::REPLY_AUTHOR,
			'to'           => ['https://www.w3.org/ns/activitystreams#Public'],
			'content'      => 'text',
		]);

		self::assertContains(self::REPLY, $this->requests);
	}
}
