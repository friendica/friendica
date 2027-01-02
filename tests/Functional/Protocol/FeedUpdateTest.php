<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol;

use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Core\Protocol;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Contact;
use Friendica\Model\ItemURI;
use Friendica\Model\Post;
use Friendica\Model\Tag;
use Friendica\Protocol\Feed;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;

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

	private static function entryWith(string $description, string $date, string $enclosure = ''): string
	{
		return '<item><guid isPermaLink="false">abc</guid><link>' . self::PAGE . '</link><title>Title</title>'
			. '<description>' . htmlspecialchars($description) . '</description><pubDate>' . $date . '</pubDate>'
			. ($enclosure !== '' ? '<enclosure url="' . $enclosure . '" length="1000" type="image/png"/>' : '') . '</item>';
	}

	private function getPictures(): array
	{
		return array_column(DBA::selectToArray('post-media', ['url'], ['uri-id' => $this->getPosts()[0]['uri-id'], 'type' => PostMedia::TYPE_IMAGE]), 'url');
	}

	public function testUnchangedPictureInBodyIsKept(): void
	{
		$picture = 'https://feed.example/keep.png';
		$this->import(self::entryWith('Old text <img src="' . $picture . '">', self::OLD));
		Post\Link::getByLink($this->getPosts()[0]['uri-id'], $picture);
		self::assertSame([$picture], $this->getPictures());

		$this->import(self::entryWith('New text <img src="' . $picture . '">', self::NEW));

		self::assertSame([$picture], $this->getPictures());
	}

	public function testUnchangedEnclosureKeepsDate(): void
	{
		$picture = 'https://feed.example/same.png';
		$this->import(self::entryWith('Text', self::OLD, $picture));
		$this->import(self::entryWith('Text', self::NEW, $picture));

		self::assertSame('2026-12-30 10:00:00', $this->getPosts()[0]['edited']);
	}

	public function testNewEnclosureReplacesTheOldOne(): void
	{
		$this->import(self::entryWith('Text', self::OLD, 'https://feed.example/old.png'));
		$this->import(self::entryWith('Text', self::NEW, 'https://feed.example/new.png'));

		self::assertSame(['https://feed.example/new.png'], $this->getPictures());
	}

	public function testHashtagsAreReplaced(): void
	{
		$this->import(self::entryWith('Text #oldtag', self::OLD));
		$this->import(self::entryWith('Text #newtag', self::NEW));

		self::assertSame(['newtag'], array_column(Tag::getByURIId($this->getPosts()[0]['uri-id'], [Tag::HASHTAG]), 'name'));
	}

	public function testNewDateAloneWithHashtagCreatesNoHistory(): void
	{
		$this->import(self::entryWith('Text #tag', self::OLD));
		$this->import(self::entryWith('Text #tag', self::NEW));

		self::assertSame(0, DBA::count('post-history', ['uri-id' => $this->getPosts()[0]['uri-id']]));
	}

	public function testPictureThatIsAlsoThePagePreviewIsKept(): void
	{
		$picture = 'https://feed.example/preview.png';
		DBA::insert('parsed_url', [
			'url_hash' => hash('sha256', self::PAGE),
			'url'      => self::PAGE,
			'content'  => serialize(['url' => self::PAGE, 'type' => 'link', 'images' => [['src' => $picture, 'width' => 600, 'height' => 400]]]),
			'created'  => DateTimeFormat::utcNow(),
			'expires'  => DateTimeFormat::utc('now + 1 day'),
		]);
		$this->contact['fetch_further_information'] = LocalRelationship::FFI_INFORMATION;

		$this->import(self::entryWith('Old text <img src="' . $picture . '">', self::OLD));
		self::assertSame([$picture], $this->getPictures());

		$this->import(self::entryWith('New text <img src="' . $picture . '">', self::NEW));

		self::assertSame([$picture], $this->getPictures());
	}

	public function testUpdateWithUnchangedBodyResetsRenderedBody(): void
	{
		$this->import(self::entry('abc', 'Old', self::OLD));
		$condition = ['uri-id' => $this->getPosts()[0]['uri-id']];
		DBA::update('post-content', ['rendered-hash' => 'hash', 'rendered-html' => 'html'], $condition);

		$this->import(self::entry('abc', 'New', self::NEW));

		self::assertSame('', DBA::selectFirst('post-content', ['rendered-hash'], $condition)['rendered-hash']);
	}

	private function setPage(string $title): void
	{
		DBA::insert('parsed_url', [
			'url_hash' => hash('sha256', self::PAGE),
			'url'      => self::PAGE,
			'content'  => serialize(['url' => self::PAGE, 'type' => 'link', 'title' => $title]),
			'created'  => DateTimeFormat::utcNow(),
			'expires'  => DateTimeFormat::utc('now + 1 day'),
		], Database::INSERT_UPDATE);
		$this->contact['fetch_further_information'] = LocalRelationship::FFI_INFORMATION;
	}

	public static function dataPageTitles(): array
	{
		return [
			'title'              => ['Page'],
			'special characters' => ['[Live] "Q&A" <b> \'Ä\''],
			'long title'         => [str_repeat('Ä', 300)],
			'no title'           => [''],
		];
	}

	#[DataProvider('dataPageTitles')]
	public function testUnchangedPageInformationKeepsDate(string $title): void
	{
		$this->setPage($title);

		$this->import(self::entryWith('Text', self::OLD));
		$this->import(self::entryWith('Text', self::NEW));

		self::assertSame('2026-12-30 10:00:00', $this->getPosts()[0]['edited']);
	}

	public function testChangedPageInformationUpdatesPost(): void
	{
		$this->setPage('Old page');
		$this->import(self::entryWith('Text', self::OLD));

		$this->setPage('New page');
		$this->import(self::entryWith('Text', self::NEW));

		$post = $this->getPosts()[0];
		self::assertSame('2026-12-30 11:00:00', $post['edited']);
		self::assertSame(['New page'], array_column(DBA::selectToArray('post-media', ['name'], ['uri-id' => $post['uri-id']]), 'name'));
	}

	public function testDateInTheFutureDoesNotBlockLaterUpdates(): void
	{
		$this->import(self::entryWith('Text', self::OLD));
		$this->import(self::entryWith('Wrong date', DateTimeFormat::utc('now + 10 hours', DATE_RSS)));

		self::assertLessThanOrEqual(DateTimeFormat::utcNow(), $this->getPosts()[0]['edited']);
	}
}
