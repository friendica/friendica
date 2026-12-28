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
		$items = '';
		for ($i = 0; $i < self::ENTRIES; $i++) {
			$date = DateTimeFormat::utc('now - ' . ($i + 1) . ' months', DateTimeFormat::ATOM);
			$items .= '<item><title>Entry ' . $i . '</title><description>Text ' . $i . '</description><guid isPermaLink="false">entry-' . $i . '</guid><pubDate>' . $date . '</pubDate></item>';
		}

		$xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Feed</title>' . $items . '</channel></rss>';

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
