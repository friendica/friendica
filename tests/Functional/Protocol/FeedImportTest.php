<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol;

use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\User;
use Friendica\Protocol\Feed;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;

class FeedImportTest extends FixtureTestCase
{
	private const UID = 1042;

	// friendcontact of user 1042 in api.fixture.php
	private const CONTACT_ID = 3044;

	private const ENTRIES = 6;

	protected function setUp(): void
	{
		parent::setUp();

		// The entries 0 to 2 are imported by a regular poll
		DI::config()->set('system', 'max_feed_items', 2);
		DI::config()->set('system', 'dbclean-expire-days', 0);

		DBA::update('contact', ['network' => Protocol::FEED], ['uri-id' => 20044]);
		DBA::update('contact', ['notify_new_posts' => Contact::NOTIFY_NEW_POSTS_ALL], ['id' => self::CONTACT_ID]);
	}

	public function testRegularImportIsLimited(): void
	{
		$this->import(false);

		self::assertSame(['Entry 0', 'Entry 1', 'Entry 2'], array_column($this->getPosts(), 'title'));
	}

	public function testAllEntriesAreImported(): void
	{
		$this->import(true);

		$this->assertOnlyOldEntriesAreBackfilled();
	}

	public function testOldestEntryIsTheFirstInTheFeed(): void
	{
		$this->importFeed(true, $this->getFeed(array_reverse($this->getItems())));

		$this->assertOnlyOldEntriesAreBackfilled();
	}

	public function testEntriesWithoutDateAreNotBackfilled(): void
	{
		$items = preg_replace('#<pubDate>.*?</pubDate>#', '', $this->getItems());

		$this->importFeed(true, $this->getFeed($items));

		self::assertEqualsCanonicalizing(['Entry 0', 'Entry 1', 'Entry 2'], array_column($this->getPosts(), 'title'));
	}

	public function testRdfEntryWithoutDateDoesNotStopTheImport(): void
	{
		$items = '<item rdf:about="https://example.com/1"><title>Dated</title><guid xmlns="">entry-1</guid><dc:date>' . DateTimeFormat::utc('now - 1 month', DateTimeFormat::ATOM) . '</dc:date></item>'
			. '<item rdf:about="https://example.com/2"><title>Undated</title><guid xmlns="">entry-2</guid></item>';

		$this->importFeed(false, '<?xml version="1.0" encoding="UTF-8"?><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns="http://purl.org/rss/1.0/" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Feed</title></channel>' . $items . '</rdf:RDF>');

		self::assertCount(2, $this->getPosts());
	}

	private function assertOnlyOldEntriesAreBackfilled(): void
	{
		$posts = $this->getPosts();
		self::assertCount(self::ENTRIES, $posts);

		foreach ($posts as $index => $post) {
			$backfilled = $index > 2;
			self::assertSame($backfilled, $post['received'] === $post['created'], $post['title']);
			self::assertSame(!$backfilled, (bool) $post['unseen'], $post['title']);
			self::assertSame(!$backfilled, DBA::exists('post-user-notification', ['uri-id' => $post['uri-id'], 'uid' => self::UID]), $post['title']);
		}
	}

	public function testOlderEntriesAreAddedToImportedOnes(): void
	{
		$this->import(false);
		$this->import(true);
		$this->import(true);

		self::assertCount(self::ENTRIES, $this->getPosts());
	}

	private function import(bool $allEntries): void
	{
		$this->importFeed($allEntries, $this->getFeed($this->getItems()));
	}

	/**
	 * @return string[]
	 */
	private function getItems(): array
	{
		$items = [];
		for ($i = 0; $i < self::ENTRIES; $i++) {
			$date    = DateTimeFormat::utc('now - ' . ($i + 1) . ' months', DateTimeFormat::ATOM);
			$items[] = '<item><title>Entry ' . $i . '</title><description>Text ' . $i . '</description><guid isPermaLink="false">entry-' . $i . '</guid><pubDate>' . $date . '</pubDate></item>';
		}

		return $items;
	}

	/**
	 * @param string[] $items
	 */
	private function getFeed(array $items): string
	{
		return '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Feed</title>' . implode('', $items) . '</channel></rss>';
	}

	private function importFeed(bool $allEntries, string $xml): void
	{
		$importer = User::getOwnerDataById(self::UID);
		$contact  = DBA::selectFirst('contact', [], ['id' => self::CONTACT_ID]);

		if ($allEntries) {
			Feed::importAll($xml, $importer, $contact);
		} else {
			Feed::import($xml, $importer, $contact);
		}
	}

	private function getPosts(): array
	{
		return DBA::selectToArray('post-user-view', ['uri-id', 'title', 'created', 'received', 'unseen'], ['uid' => self::UID, 'network' => Protocol::FEED], ['order' => ['created' => true]]);
	}
}
