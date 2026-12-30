<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol;

use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Core\Protocol;
use Friendica\DI;
use Friendica\Model\Post\Delayed;
use Friendica\Model\User;
use Friendica\Protocol\Feed;
use Friendica\Test\DiceHttpMockHandlerTrait;
use Friendica\Test\MockedTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Worker\DelayedPublish;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\RequestInterface;

/**
 * A poll only requests the pages of the feed entries that are going to be imported
 */
class FeedKnownEntriesTest extends MockedTestCase
{
	use DiceHttpMockHandlerTrait;

	private const UID = 1042;

	// friendcontact of user 1042 in api.fixture.php
	private const CONTACT_ID     = 3044;
	private const CONTACT_URI_ID = 20044;

	private const RATING_WEEKLY      = 9;
	private const RATING_TWICE_A_DAY = 7;

	/** @var string Base of all URLs, it differs in every test since the results of the requests are cached */
	private string $base;

	/** @var string[] Paths of the requested entries */
	private array $requests = [];

	protected function setUp(): void
	{
		parent::setUp();

		$this->setupHttpMockHandler();

		// The remote server is an IP literal from TEST-NET-2, it needs no DNS entry
		DI::config()->set('system', 'block_private_addresses', false);
		DI::config()->set('system', 'dbclean-expire-days', 60);
		DI::config()->set('system', 'adjust_poll_frequency', true);

		DI::dba()->update('contact', ['network' => Protocol::FEED], ['uri-id' => self::CONTACT_URI_ID]);

		$this->base = 'https://198.51.100.1/' . uniqid();

		// The mock handler supports the options that are used to resolve a link
		$this->httpRequestHandler->setHandler(
			fn (RequestInterface $request, array $options): PromiseInterface => (new MockHandler([$this->respond($request)]))($request, $options),
		);
	}

	protected function tearDown(): void
	{
		$this->tearDownHandler();

		parent::tearDown();
	}

	/**
	 * Every entry link redirects to the page of the article, except for the one that isn't reachable
	 */
	private function respond(RequestInterface $request): Response
	{
		$path = substr((string) $request->getUri(), strlen($this->base));
		if (str_starts_with($path, '/entry/')) {
			$this->requests[] = $path;

			if ($path === '/entry/offline') {
				throw new ConnectException('Connection refused', $request);
			}

			return new Response(302, ['Location' => $this->base . str_replace('/entry/', '/article/', $path)]);
		}

		return new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], '<!DOCTYPE html><html><head><title>Article</title></head><body><p>Article</p></body></html>');
	}

	private function entry(string $name, string $date = '', ?string $guid = null): string
	{
		return '<item><title>' . $name . '</title><description>Text of ' . $name . '</description>'
			. '<link>' . $this->base . '/entry/' . $name . '</link>'
			. '<guid isPermaLink="false">' . ($guid ?? $this->base . '/guid/' . $name) . '</guid>'
			. ($date !== '' ? '<pubDate>' . DateTimeFormat::utc($date, DateTimeFormat::ATOM) . '</pubDate>' : '') . '</item>';
	}

	private static function feed(string ...$entries): string
	{
		return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Feed</title>' . implode('', $entries) . '</channel></rss>';
	}

	/**
	 * @return string[] Paths of the entries that had been requested during this poll
	 */
	private function poll(string $xml): array
	{
		$this->requests = [];

		Feed::import($xml, User::getOwnerDataById(self::UID), DI::dba()->selectFirst('contact', [], ['id' => self::CONTACT_ID]));

		return $this->requests;
	}

	/**
	 * @return array<string, string> Links of the imported posts, keyed by their title
	 */
	private function getLinks(): array
	{
		$posts = DI::dba()->selectToArray('post-user-view', ['title', 'plink'], ['uid' => self::UID, 'network' => Protocol::FEED], ['order' => ['title']]);

		return array_column($posts, 'plink', 'title');
	}

	private function getRating(): int
	{
		return (int) DI::dba()->selectFirst('contact', ['rating'], ['id' => self::CONTACT_ID])['rating'];
	}

	public function testOnlyNewEntriesAreRequested(): void
	{
		$known = $this->entry('known', 'now - 5 days');
		self::assertSame(['/entry/known'], $this->poll(self::feed($known)));

		$xml = self::feed($this->entry('new', 'now - 3 days'), $known, $this->entry('old', 'now - 100 days'));
		self::assertSame(['/entry/new'], $this->poll($xml));
		self::assertSame([], $this->poll($xml));

		self::assertSame(['known' => $this->base . '/article/known', 'new' => $this->base . '/article/new'], $this->getLinks());
	}

	public function testDiscardedEntriesAreNotRequested(): void
	{
		$old   = str_replace('</item>', '<enclosure url="' . $this->base . '/entry/file"/></item>', $this->entry('old', 'now - 100 days'));
		$empty = '<item><link>' . $this->base . '/entry/empty</link><pubDate>' . DateTimeFormat::utc('now - 3 days', DateTimeFormat::ATOM) . '</pubDate></item>';

		self::assertSame([], $this->poll(self::feed($old, $empty)));
		self::assertSame([], $this->getLinks());
	}

	public static function dataStoredUri(): array
	{
		return [
			'uri with whitespace' => ["\n\t%s/guid/known\n"],
			'uri is shortened'    => ['%s/guid/' . str_repeat('known', 60)],
		];
	}

	#[DataProvider('dataStoredUri')]
	public function testKnownEntryIsFoundByItsStoredUri(string $guid): void
	{
		$xml = self::feed($this->entry('known', 'now - 5 days', sprintf($guid, $this->base)));

		self::assertSame(['/entry/known'], $this->poll($xml));
		self::assertSame([], $this->poll($xml));
		self::assertCount(1, $this->getLinks());
	}

	public function testEntryReceivedViaActivityPubIsNotRequested(): void
	{
		$xml = self::feed($this->entry('known', 'now - 5 days'));
		$this->poll($xml);

		DI::dba()->update('post-user', ['network' => Protocol::ACTIVITYPUB], ['uid' => self::UID, 'network' => Protocol::FEED]);

		self::assertSame([], $this->poll($xml));
		self::assertSame([], $this->getLinks());
	}

	public function testEntryKnownAsPublicCopyIsImported(): void
	{
		$xml = self::feed($this->entry('known', 'now - 5 days'));
		$this->poll($xml);

		DI::dba()->update('post-user', ['uid' => 0], ['uid' => self::UID, 'network' => Protocol::FEED]);
		self::assertSame([], $this->getLinks());

		self::assertSame(['/entry/known'], $this->poll($xml));
		self::assertSame(['known' => $this->base . '/article/known'], $this->getLinks());
	}

	public function testUnreachableEntryIsImportedWithItsOriginalLink(): void
	{
		$this->poll(self::feed($this->entry('offline', 'now - 5 days')));

		self::assertSame(['offline' => $this->base . '/entry/offline'], $this->getLinks());
	}

	public function testMirroredEntryIsRequestedOnce(): void
	{
		DI::dba()->update('contact', ['remote_self' => LocalRelationship::MIRROR_OWN_POST], ['id' => self::CONTACT_ID]);

		$xml = self::feed($this->entry('mirrored', 'now - 5 days'));
		self::assertSame(['/entry/mirrored'], $this->poll($xml));

		$delayed = DI::dba()->selectToArray('delayed-post', ['id', 'uri'], ['uid' => self::UID]);
		self::assertCount(1, $delayed);
		self::assertSame([], $this->poll($xml), 'The entry is queued');

		$queued = Delayed::getParametersForid($delayed[0]['id']);
		DelayedPublish::execute($queued['item'], $queued['notify'], $queued['taglist'], $queued['attachments'], $queued['unprepared'], $queued['uri']);

		$condition = ['uid' => self::UID, 'uri' => $delayed[0]['uri'], 'origin' => true];
		self::assertFalse(DI::dba()->exists('delayed-post', ['uid' => self::UID]));
		self::assertSame(1, DI::dba()->count('post-user-view', $condition));
		self::assertSame([], $this->poll($xml), 'The entry is published');
		self::assertFalse(DI::dba()->exists('delayed-post', ['uid' => self::UID]));
	}

	public function testEntryWithoutDateIsImported(): void
	{
		$xml = self::feed($this->entry('undated'));

		self::assertSame(['/entry/undated'], $this->poll($xml));
		self::assertSame(['undated' => $this->base . '/article/undated'], $this->getLinks());
		self::assertSame([], $this->poll($xml));
	}

	public function testOldEntriesCountForThePollFrequency(): void
	{
		$this->poll(self::feed($this->entry('old', 'now - 400 days'), $this->entry('older', 'now - 410 days')));

		self::assertSame(self::RATING_WEEKLY, $this->getRating());
	}

	public function testStoredDateOfKnownEntriesCountsForThePollFrequency(): void
	{
		$this->poll(self::feed($this->entry('first', 'now - 3 days'), $this->entry('second', 'now - 5 days')));
		self::assertSame(self::RATING_TWICE_A_DAY, $this->getRating());

		DI::dba()->update('contact', ['rating' => 0], ['id' => self::CONTACT_ID]);

		$this->poll(self::feed($this->entry('first', 'now - 400 days'), $this->entry('second', 'now - 410 days')));
		self::assertSame(self::RATING_TWICE_A_DAY, $this->getRating());
	}

	public function testDryRunRequestsNoEntry(): void
	{
		$result = Feed::import(self::feed($this->entry('new', 'now - 3 days')));

		self::assertSame('Feed', $result['header']['author-name']);
		self::assertSame([], $this->requests);
	}
}
