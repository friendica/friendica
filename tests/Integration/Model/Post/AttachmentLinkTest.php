<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Model\Post;

use Friendica\Core\Protocol;
use Friendica\Core\Storage\Type\Database;
use Friendica\Core\Worker;
use Friendica\DI;
use Friendica\Model\Attach;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Protocol\Activity;
use Friendica\Test\ApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** Verifies which data of a linked file is stored with a post. */
class AttachmentLinkTest extends ApiTestCase
{
	private const OTHER_UID = 1043;
	private const FILENAME  = 'fixture.txt';

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('storage', 'name', Database::NAME);

		$user = DI::dba()->selectFirst('user', [], ['uid' => self::SELF_USER['uid']]);
		DI::dba()->insert('user', array_merge($user, ['uid' => self::OTHER_UID, 'username' => 'Other contact', 'nickname' => 'othercontact', 'guid' => '43']));
		$self = DI::dba()->selectFirst('contact', [], ['id' => self::OTHER_USER['id']]);
		unset($self['id']);
		DI::dba()->insert('contact', array_merge($self, ['uid' => self::OTHER_UID, 'self' => true]));
	}

	/** @return array<string, array{string}> */
	public static function links(): array
	{
		return [
			'plain url'        => ['[url]%s[/url]'],
			'url with text'    => ['[url=%s]file[/url]'],
			'audio'            => ['[audio]%s[/audio]'],
			'video'            => ['[video]%s[/video]'],
			'attachment block' => ["[attachment type='link' url='%1\$s' title='file']text[/attachment]"],
		];
	}

	#[DataProvider('links')]
	public function testRestrictedFileOfTheAuthorProvidesData(string $link): void
	{
		$id = $this->storeFile(self::SELF_USER['uid'], '<' . self::SELF_USER['cid'] . '>');

		self::assertTrue($this->hasFileData($this->insertPost(sprintf($link, $this->url($id))), $id));
	}

	#[DataProvider('links')]
	public function testRestrictedFileOfAnotherUserProvidesNoData(string $link): void
	{
		$id = $this->storeFile(self::OTHER_UID, '<' . self::SELF_USER['cid'] . '>');

		self::assertFalse($this->hasFileData($this->insertPost(sprintf($link, $this->url($id))), $id));
	}

	/** @return array<string, array{string}> */
	public static function restrictions(): array
	{
		return ['allow_cid' => ['allow_cid'], 'allow_gid' => ['allow_gid'], 'deny_cid' => ['deny_cid'], 'deny_gid' => ['deny_gid']];
	}

	#[DataProvider('restrictions')]
	public function testEveryRestrictionCounts(string $field): void
	{
		$id = $this->storeFile(self::OTHER_UID);
		Attach::update([$field => '<1>'], ['id' => $id]);

		self::assertFalse($this->hasFileData($this->insertPost('[url=' . $this->url($id) . ']file[/url]'), $id));
	}

	public function testUnrestrictedFileOfAnotherUserProvidesData(): void
	{
		$id = $this->storeFile(self::OTHER_UID);

		self::assertTrue($this->hasFileData($this->insertPost('[url=' . $this->url($id) . ']file[/url]'), $id));
	}

	public function testOwnerOfTheWallIsNotTheAuthor(): void
	{
		$id     = $this->storeFile(self::SELF_USER['uid'], '<' . self::SELF_USER['cid'] . '>');
		$fields = ['author-id' => self::OTHER_USER['id'], 'owner-id' => self::SELF_USER['id']];

		self::assertFalse($this->hasFileData($this->insertPost('[url=' . $this->url($id) . ']file[/url]', $fields), $id));
	}

	public function testReceivedPostWithALocalAuthorProvidesNoData(): void
	{
		$id     = $this->storeFile(self::SELF_USER['uid'], '<' . self::SELF_USER['cid'] . '>');
		$fields = ['uri' => 'https://remote.example/objects/1', 'guid' => 'remote-1', 'contact-id' => self::FRIEND_USER['id']];

		self::assertFalse($this->hasFileData($this->insertPost('[url=' . $this->url($id) . ']file[/url]', $fields, 0), $id));
	}

	public function testAttachedFilesUseTheSameRule(): void
	{
		$own     = $this->storeFile(self::SELF_USER['uid'], '<' . self::SELF_USER['cid'] . '>');
		$foreign = $this->storeFile(self::OTHER_UID, '<' . self::SELF_USER['cid'] . '>');
		$element = '[attach]href="%s" length="1" type="text/plain" title="file"[/attach]';
		$attach  = sprintf($element, $this->url($own)) . ',' . sprintf($element, $this->url($foreign));

		$inserted = $this->insertPost('text', ['attach' => $attach]);
		$updated  = $this->insertPost('another text');
		Item::update(['attach' => $attach], ['uri-id' => $updated, 'uid' => self::SELF_USER['uid']]);

		foreach ([$inserted, $updated] as $uriId) {
			self::assertTrue($this->hasFileData($uriId, $own));
			self::assertFalse($this->hasFileData($uriId, $foreign));
		}
	}

	#[DataProvider('links')]
	public function testUpdateUsesTheSameRule(string $link): void
	{
		$own     = $this->storeFile(self::SELF_USER['uid'], '<' . self::SELF_USER['cid'] . '>');
		$foreign = $this->storeFile(self::OTHER_UID, '<' . self::SELF_USER['cid'] . '>');
		$uriId   = $this->insertPost('text');

		Item::update(['body' => sprintf($link, $this->url($own))], ['uri-id' => $uriId, 'uid' => self::SELF_USER['uid']]);
		self::assertTrue($this->hasFileData($uriId, $own));

		Item::update(['body' => sprintf($link, $this->url($foreign))], ['uri-id' => $uriId, 'uid' => self::SELF_USER['uid']]);
		self::assertFalse($this->hasFileData($uriId, $foreign));
	}

	public function testUpdateOfARemotePostProvidesNoData(): void
	{
		$id    = $this->storeFile(self::SELF_USER['uid'], '<' . self::SELF_USER['cid'] . '>');
		$uriId = $this->insertPost('text');
		DI::dba()->update('post-user', ['origin' => false], ['uri-id' => $uriId]);

		Item::update(['body' => '[url=' . $this->url($id) . ']file[/url]'], ['uri-id' => $uriId, 'uid' => self::SELF_USER['uid']]);

		self::assertFalse($this->hasFileData($uriId, $id));
	}

	private function storeFile(int $uid, string $allowCid = ''): int
	{
		$id = Attach::store('content', $uid, self::FILENAME, 'text/plain', null, $allowCid);
		self::assertIsInt($id);

		return $id;
	}

	private function url(int $id): string
	{
		return DI::baseUrl() . '/attach/' . $id;
	}

	private function insertPost(string $body, array $fields = [], int $notify = Worker::PRIORITY_HIGH): int
	{
		$id = Item::insert(array_merge([
			'uid'        => self::SELF_USER['uid'],
			'network'    => Protocol::DFRN,
			'verb'       => Activity::POST,
			'gravity'    => Item::GRAVITY_PARENT,
			'contact-id' => self::SELF_USER['cid'],
			'author-id'  => self::SELF_USER['id'],
			'owner-id'   => self::SELF_USER['id'],
			'body'       => $body,
			'allow_cid'  => '',
			'allow_gid'  => '',
			'deny_cid'   => '',
			'deny_gid'   => '',
			'private'    => Item::PUBLIC,
		], $fields), $notify);

		$post = Post::selectFirst(['uri-id'], ['id' => $id]);
		self::assertIsArray($post);

		return $post['uri-id'];
	}

	private function hasFileData(int $uriId, int $id): bool
	{
		$media = DI::dba()->selectFirst('post-media', ['attach-id', 'name', 'size'], ['uri-id' => $uriId, 'url' => $this->url($id)]);
		self::assertIsArray($media, 'The link itself is always stored.');

		if ($media['attach-id'] === null) {
			self::assertNotSame(self::FILENAME, $media['name']);
			return false;
		}

		self::assertSame([$id, self::FILENAME, 7], [$media['attach-id'], $media['name'], $media['size']]);
		return true;
	}
}
