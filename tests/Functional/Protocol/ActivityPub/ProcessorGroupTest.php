<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\DI;
use Friendica\Domain\Post\ItemURI;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Base\Util\Strings;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

class ProcessorGroupTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	// The remote servers are IP literals from TEST-NET-2, they need no DNS entry
	private const AUTHOR = 'https://198.51.100.1/users/alice';

	private const GROUP = 'https://198.51.100.2/groups/test';

	private const NOTE = 'https://198.51.100.1/objects/1';

	/** @var string[] */
	private array $requestedUrls = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		DI::config()->set('system', 'block_private_addresses', false);

		// Both are known contacts, but there is no cached AP data for the group
		$this->createContact(self::AUTHOR, 'alice');
		$this->createContact(self::GROUP, 'test');
	}

	protected function tearDown(): void
	{
		$this->tearDownFixtures();

		parent::tearDown();
	}

	private function createContact(string $url, string $nick): void
	{
		DI::dba()->insert('contact', [
			'uid'     => 0,
			'name'    => $nick,
			'nick'    => $nick,
			'url'     => $url,
			'nurl'    => Strings::normaliseLink($url),
			'uri-id'  => ItemURI::getIdByURI($url),
			'network' => 'apub',
			// Both are set by default in the database
			'pending' => false,
			'blocked' => false,
			'created' => '2026-12-01 12:00:00',
		]);
	}

	private function serveGroup(): void
	{
		$actor = json_encode([
			'@context'          => 'https://www.w3.org/ns/activitystreams',
			'id'                => self::GROUP,
			'type'              => 'Group',
			'preferredUsername' => 'test',
			'name'              => 'test',
			'inbox'             => self::GROUP . '/inbox',
		]);

		$this->httpRequestHandler->setHandler(function (RequestInterface $request) use ($actor): PromiseInterface {
			$this->requestedUrls[] = (string) $request->getUri();

			return Create::promiseFor(
				(string) $request->getUri() === self::GROUP
					? new Response(200, ['Content-Type' => 'application/activity+json'], $actor)
					: new Response(404),
			);
		});
	}

	private function createNote(array $receiverUrls, string $content): array
	{
		return Processor::createItem([
			'id'                    => self::NOTE,
			'reply-to-id'           => self::NOTE,
			'author'                => self::AUTHOR,
			'actor'                 => self::AUTHOR,
			'receiver'              => [0],
			'object_type'           => 'as:Note',
			'receiver_urls'         => $receiverUrls,
			'mediatype'             => 'text/bbcode',
			'name'                  => '',
			'content'               => $content,
			'summary'               => '',
			'tags'                  => [],
			'transmitted-languages' => [],
			'sensitive'             => false,
			'published'             => '2026-12-25T12:00:00Z',
			'updated'               => '2026-12-25T12:00:00Z',
			'sc:identifier'         => '',
			'diaspora:guid'         => '',
			'location'              => null,
			'generator'             => null,
		], false);
	}

	public function testUnknownGroupIsDetectedViaAudience(): void
	{
		$this->serveGroup();

		$item = $this->createNote(['as:audience' => [self::GROUP]], 'content');

		self::assertTrue($item['isGroup']);
		self::assertSame(self::GROUP, $item['owner-link']);
		self::assertSame(self::GROUP, $item['group-link']);
	}

	public function testUnknownGroupIsDetectedViaExclusiveMention(): void
	{
		$this->serveGroup();

		$item = $this->createNote([], '![url=' . self::GROUP . ']test[/url]');

		self::assertTrue($item['isGroup']);
		self::assertSame(self::GROUP, $item['owner-link']);
		self::assertSame(self::GROUP, $item['group-link']);
	}

	public function testPublicCollectionInAudienceIsNotFetched(): void
	{
		$this->serveGroup();

		$item = $this->createNote(['as:audience' => [ActivityPub::PUBLIC_COLLECTION]], 'content');

		self::assertFalse($item['isGroup']);
		self::assertSame(self::AUTHOR, $item['owner-link']);
		self::assertSame([], $this->requestedUrls);
	}
}
