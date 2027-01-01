<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Post;

use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Core\Protocol;
use Friendica\Core\Storage\Type\Database;
use Friendica\Core\Worker;
use Friendica\DI;
use Friendica\Model\Attach;
use Friendica\Model\Item;
use Friendica\Model\Photo;
use Friendica\Protocol\Activity;
use Friendica\Protocol\Feed;
use Friendica\Test\ApiTestCase;
use Friendica\Worker\DelayedPublish;

/** Mirrored posts are stored as posts of the user, but their content is written by somebody else. */
class MirroredPostTest extends ApiTestCase
{
	private const FILENAME = 'fixture.txt';
	private const PHOTO    = '0123456789abcdef0123456789abcdef';

	private string $owner;

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('storage', 'name', Database::NAME);
		$this->owner = '<' . self::SELF_USER['cid'] . '>';
	}

	public function testMirroredFeedLeavesTheFilesOfTheUserAlone(): void
	{
		$id  = $this->storeFile();
		$url = $this->url($id);

		$this->importFeed('Entry &lt;a href="' . $url . '"&gt;link&lt;/a&gt; [attachment]' . $url . '[/attachment]', $url);

		$this->assertFileUntouched($id);
	}

	public function testMirroredContactLeavesTheFilesOfTheUserAlone(): void
	{
		$id = $this->storeFile();

		$this->mirror('text [url=' . $this->url($id) . ']link[/url] [attachment]' . $this->url($id) . '[/attachment]');

		$this->assertFileUntouched($id);
	}

	public function testMirroredContactLeavesThePhotosOfTheUserAlone(): void
	{
		$image = $this->storePhoto();

		$this->mirror('text ' . $image);

		self::assertSame($this->owner, Photo::selectFirst(['allow_cid'], ['resource-id' => self::PHOTO])['allow_cid']);
	}

	public function testOwnPostStillSharesItsFilesAndPhotos(): void
	{
		$id    = $this->storeFile();
		$image = $this->storePhoto();

		$post = [
			'uid'       => self::SELF_USER['uid'],
			'network'   => Protocol::DFRN,
			'verb'      => Activity::POST,
			'gravity'   => Item::GRAVITY_PARENT,
			'private'   => Item::PUBLIC,
			'body'      => 'text ' . $image . ' [attachment]' . $this->url($id) . '[/attachment]',
			'allow_cid' => '',
			'allow_gid' => '',
			'deny_cid'  => '',
			'deny_gid'  => '',
		];
		self::assertGreaterThan(0, Item::insert($post, Worker::PRIORITY_HIGH));

		self::assertSame('', Attach::selectFirst(['allow_cid'], ['id' => $id])['allow_cid']);
		self::assertSame('', Photo::selectFirst(['allow_cid'], ['resource-id' => self::PHOTO])['allow_cid']);
	}

	private function assertFileUntouched(int $id): void
	{
		$media = DI::dba()->selectToArray('post-media', ['uri-id', 'attach-id', 'name'], ['url' => $this->url($id)]);

		self::assertNotEmpty($media, 'The link itself is stored.');
		foreach ($media as $row) {
			self::assertTrue(DI::dba()->exists('post-user', ['uri-id' => $row['uri-id']]));
			self::assertNull($row['attach-id']);
			self::assertNotSame(self::FILENAME, $row['name']);
		}
		self::assertSame($this->owner, Attach::selectFirst(['allow_cid'], ['id' => $id])['allow_cid'], 'The permissions of the file must not change.');
	}

	private function storeFile(): int
	{
		$id = Attach::store('content', self::SELF_USER['uid'], self::FILENAME, 'text/plain', null, $this->owner);
		self::assertIsInt($id);

		return $id;
	}

	/** @return string BBCode of the stored photo */
	private function storePhoto(): string
	{
		DI::dba()->insert('photo', ['uid' => self::SELF_USER['uid'], 'contact-id' => 0, 'resource-id' => self::PHOTO, 'type' => 'image/png', 'filename' => 'fixture.png', 'data' => '', 'allow_cid' => $this->owner, 'allow_gid' => '', 'deny_cid' => '', 'deny_gid' => '']);

		return '[img]' . DI::baseUrl() . '/photo/' . self::PHOTO . '-0.png[/img]';
	}

	private function url(int $id): string
	{
		return DI::baseUrl() . '/attach/' . $id;
	}

	private function importFeed(string $description, string $enclosure): void
	{
		DI::dba()->update('contact', ['network' => Protocol::FEED, 'remote_self' => LocalRelationship::MIRROR_OWN_POST], ['id' => self::FRIEND_USER['id']]);
		$contact  = DI::dba()->selectFirst('contact', [], ['id' => self::FRIEND_USER['id']]);
		$importer = DI::dba()->selectFirst('user', [], ['uid' => self::SELF_USER['uid']]);

		Feed::import('<?xml version="1.0"?><rss version="2.0"><channel><title>Feed</title><link>https://feed.example/</link><item><title>Title</title><link>https://feed.example/1</link>'
			. '<description>' . $description . '</description><enclosure url="' . $enclosure . '" type="text/plain" length="1"/><pubDate>' . date(DATE_RSS) . '</pubDate></item></channel></rss>', $importer, $contact);

		$job = DI::dba()->selectFirst('workerqueue', ['parameter'], ['command' => 'DelayedPublish']);
		self::assertIsArray($job, 'Mirrored feed entries are published by the worker.');
		DelayedPublish::execute(...json_decode((string) $job['parameter'], true));
	}

	private function mirror(string $body): void
	{
		DI::dba()->update('contact', ['remote_self' => LocalRelationship::MIRROR_OWN_POST], ['id' => self::FRIEND_USER['id']]);
		$contact = DI::dba()->selectFirst('contact', [], ['id' => self::FRIEND_USER['id']]);

		$item = [
			'uid'         => self::SELF_USER['uid'],
			'uri'         => 'https://remote.example/objects/1',
			'guid'        => 'remote-1',
			'network'     => Protocol::DFRN,
			'verb'        => Activity::POST,
			'gravity'     => Item::GRAVITY_PARENT,
			'contact-id'  => self::FRIEND_USER['id'],
			'author-id'   => 3045,
			'author-link' => 'https://friendica.local/profile/friendcontact',
			'owner-id'    => 3045,
			'app'         => '',
			'private'     => Item::PUBLIC,
			'body'        => $body,
		];

		self::assertTrue(Item::isRemoteSelf($contact, $item));
		self::assertGreaterThan(0, Item::insert($item, Worker::PRIORITY_HIGH));
	}
}
