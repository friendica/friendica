<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol;

use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\ItemURI;
use Friendica\Model\Post;
use Friendica\Protocol\Feed;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;

/**
 * Newer versions of feed entries have to update the existing post
 */
class FeedUpdateTest extends FixtureTestCase
{
	private const UID = 1042;

	private const FEED = 'https://feed.example/news';

	private const PAGE = 'https://feed.example/articles/abc';

	private const OLD = 'Wed, 30 Dec 2026 10:00:00 GMT';

	private const NEW = 'Wed, 30 Dec 2026 11:00:00 GMT';

	private array $contact;

	protected function setUp(): void
	{
		parent::setUp();

		// The public contact is the author of the posts, it must not be probed
		$uriId = ItemURI::insert(['uri' => self::FEED]);
		foreach ([0, self::UID] as $uid) {
			DBA::insert('contact', [
				'uid'            => $uid,
				'uri-id'         => $uriId,
				'last-update'    => DateTimeFormat::utcNow(),
				'success_update' => DateTimeFormat::utcNow(),
				'name'           => 'Feed',
				'nick'           => 'feed',
				'url'            => self::FEED,
				'nurl'           => 'http://feed.example/news',
				'poll'           => self::FEED . '/rss.xml',
				'network'        => Protocol::FEED,
				'rel'            => Contact::SHARING,
				'blocked'        => false,
				'pending'        => false,
			]);
		}

		$this->contact = DBA::selectFirst('contact', [], ['uid' => self::UID, 'nurl' => 'http://feed.example/news']);
	}

	private static function entry(string $guid, string $title, string $date, string $link = self::PAGE): string
	{
		return '<item><guid isPermaLink="false">' . $guid . '</guid><link>' . $link . '</link><title>' . $title . '</title>'
			. '<description>Description</description>' . ($date !== '' ? '<pubDate>' . $date . '</pubDate>' : '') . '</item>';
	}

	private function import(string ...$entries): void
	{
		$xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Feed</title><link>' . self::FEED . '</link>'
			. implode('', $entries) . '</channel></rss>';

		Feed::import($xml, ['uid' => self::UID], $this->contact);
	}

	private function getPosts(): array
	{
		return Post::selectToArray(['uri-id', 'uri', 'title', 'edited'], ['uid' => self::UID, 'contact-id' => $this->contact['id']], ['order' => ['id']]);
	}

	private function getTitles(): array
	{
		return array_column($this->getPosts(), 'title');
	}

	public function testSameGuidWithNewerDateUpdatesPost(): void
	{
		$this->import(self::entry('abc', 'Old', self::OLD));
		$this->import(self::entry('abc', 'New', self::NEW));

		$posts = $this->getPosts();
		self::assertSame(['New'], array_column($posts, 'title'));
		self::assertSame('2026-12-30 11:00:00', $posts[0]['edited']);
		self::assertSame(1, DBA::count('post-history', ['uri-id' => $posts[0]['uri-id']]));
	}

	public function testSameGuidWithSameDateKeepsPost(): void
	{
		$this->import(self::entry('abc', 'Old', self::OLD));
		$this->import(self::entry('abc', 'New', self::OLD));

		self::assertSame(['Old'], $this->getTitles());
	}

	public function testUnchangedContentKeepsDate(): void
	{
		$this->import(self::entry('abc', 'Old', self::OLD));
		$this->import(self::entry('abc', 'Old', self::NEW));

		self::assertSame('2026-12-30 10:00:00', $this->getPosts()[0]['edited']);
	}

	public function testEntryWithoutDateKeepsPost(): void
	{
		$this->import(self::entry('abc', 'Old', ''));
		$this->import(self::entry('abc', 'New', ''));

		self::assertSame(['Old'], $this->getTitles());
	}

	public function testDeletedPostIsNotUpdated(): void
	{
		$this->import(self::entry('abc', 'Old', self::OLD));
		Post::update(['deleted' => true], ['uri-id' => $this->getPosts()[0]['uri-id'], 'uid' => self::UID]);
		$this->import(self::entry('abc', 'New', self::NEW));

		self::assertSame(['Old'], $this->getTitles());
	}

	public function testMirroredEntryKeepsPost(): void
	{
		$this->import(self::entry('abc', 'Old', self::OLD));
		$this->contact['remote_self'] = LocalRelationship::MIRROR_OWN_POST;
		$this->import(self::entry('abc', 'New', self::NEW));

		self::assertSame(['Old'], $this->getTitles());
	}

	public function testOtherCounterWithNewerDateUpdatesPost(): void
	{
		$link = self::PAGE . '?at_medium=RSS';
		$this->import(self::entry(self::PAGE . '#1', 'Old', self::OLD, $link));
		$this->import(self::entry(self::PAGE . '#5', 'New', self::NEW, $link));

		$posts = $this->getPosts();
		self::assertSame(['New'], array_column($posts, 'title'));
		self::assertSame(self::PAGE . '#1', $posts[0]['uri']);
	}

	public function testSeveralCountersWithSameDateCreateSinglePost(): void
	{
		$entries = [self::entry(self::PAGE . '#5', 'Five', self::OLD), self::entry(self::PAGE . '#10', 'Ten', self::OLD)];
		$this->import(...$entries);
		$this->import(...$entries);

		// The last entry is imported first
		self::assertSame(['Ten'], $this->getTitles());
	}

	public function testPageWithDifferentEntriesCreatesSeveralPosts(): void
	{
		$this->import(self::entry(self::PAGE . '#2', 'Two', self::NEW), self::entry(self::PAGE . '#1', 'One', self::OLD));
		// The page is still known as shared when only a single entry is left in the feed
		$this->import(self::entry(self::PAGE . '#3', 'Three', 'Wed, 30 Dec 2026 12:00:00 GMT'));

		self::assertSame(['One', 'Two', 'Three'], $this->getTitles());
	}

	public function testOtherGuidWithSameLinkCreatesPost(): void
	{
		$this->import(self::entry('forecast-1', 'One', self::OLD));
		$this->import(self::entry('forecast-2', 'Two', self::NEW));

		self::assertSame(['One', 'Two'], $this->getTitles());
	}
}
