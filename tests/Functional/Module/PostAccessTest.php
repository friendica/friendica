<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Module;

use Friendica\BaseModule;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Post\Category;
use Friendica\Module\Filer\SaveTag;
use Friendica\Module\Search\Filed;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;

/**
 * Contact pages and folders show a private comment only to users with their own copy.
 */
final class PostAccessTest extends FixtureTestCase
{
	private const OWNER = 1042;
	private const OTHER = 1043;

	private const AUTHOR_CONTACT = 3043;

	private const THREAD  = 20001;
	private const COMMENT = 20002;

	private const BODY   = 'Only for the owner';
	private const FOLDER = 'folder';

	protected function setUp(): void
	{
		parent::setUp();

		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);

		foreach ([self::THREAD, self::COMMENT] as $uriId) {
			if (!DI::dba()->exists('post-user', ['uri-id' => $uriId, 'uid' => 0])) {
				$row = DI::dba()->selectFirst('post-user', [], ['uri-id' => $uriId, 'uid' => self::OWNER]);
				unset($row['id']);
				DI::dba()->insert('post-user', array_merge($row, ['uid' => 0, 'contact-id' => $row['author-id']]));
			}
		}

		$user = DI::dba()->selectFirst('user', [], ['uid' => self::OWNER]);
		DI::dba()->insert('user', array_merge($user, ['uid' => self::OTHER, 'username' => 'Other contact', 'nickname' => 'othercontact', 'guid' => '43']));
		$self = DI::dba()->selectFirst('contact', [], ['id' => self::AUTHOR_CONTACT]);
		unset($self['id']);
		DI::dba()->insert('contact', array_merge($self, ['uid' => self::OTHER, 'self' => true]));

		DI::dba()->update('post-user', ['private' => Item::PRIVATE, 'global' => true], ['uri-id' => self::COMMENT]);
		DI::dba()->update('post-content', ['body' => self::BODY], ['uri-id' => self::COMMENT]);

		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		DI::session()->clear();
		unset($_REQUEST['form_security_token']);

		parent::tearDown();
	}

	public function testContactPostsShowPrivateCommentOnlyToRecipient(): void
	{
		self::assertStringContainsString(self::BODY, Contact::getPostsFromId(self::AUTHOR_CONTACT, self::OWNER));
		self::assertStringNotContainsString(self::BODY, Contact::getPostsFromId(self::AUTHOR_CONTACT, self::OTHER));
		self::assertStringNotContainsString(self::BODY, Contact::getPostsFromId(self::AUTHOR_CONTACT, 0));
	}

	public function testFolderShowsPrivateCommentOnlyToRecipient(): void
	{
		foreach ([self::OWNER, self::OTHER] as $uid) {
			Category::storeFileByURIId(self::COMMENT, $uid, Category::FILE, self::FOLDER);
		}

		self::assertStringContainsString(self::BODY, $this->openFolders(self::OWNER));
		self::assertStringNotContainsString(self::BODY, $this->openFolders(self::OTHER));
	}

	public function testRecipientCanFilePrivateComment(): void
	{
		$this->saveToFolder(self::COMMENT, self::OWNER, self::OWNER);

		self::assertTrue($this->isFiled(self::COMMENT, self::OWNER));
	}

	public function testPublicPostCanBeFiledByTheCopyOfAnotherUser(): void
	{
		$this->saveToFolder(self::THREAD, self::OWNER, self::OTHER);

		self::assertTrue($this->isFiled(self::THREAD, self::OTHER));
	}

	public function testOtherUserCanNotFilePrivateComment(): void
	{
		foreach ([0, self::OWNER] as $copyUid) {
			try {
				$this->saveToFolder(self::COMMENT, $copyUid, self::OTHER);
				self::fail('Expected a NotFoundException');
			} catch (NotFoundException) {
				self::assertFalse($this->isFiled(self::COMMENT, self::OTHER));
			}
		}
	}

	private function openFolders(int $uid): string
	{
		$this->useHttpMethod();
		$this->logIn($uid);

		$module = DI::getDice()->create(Filed::class, [[], []]);

		return (string) $module->handleRequest(new ServerRequest('GET', 'https://friendica.local/filed'))->getBody();
	}

	/**
	 * Only calls the POST handler, because rawContent() ends with exit.
	 */
	private function saveToFolder(int $uriId, int $copyUid, int $uid): void
	{
		$id = Post::selectFirst(['id'], ['uri-id' => $uriId, 'uid' => $copyUid])['id'];

		$this->logIn($uid);
		$_REQUEST['form_security_token'] = BaseModule::getFormSecurityToken('action');

		$module = DI::getDice()->create(SaveTag::class, [[], ['id' => $id]]);
		(new \ReflectionMethod($module, 'post'))->invoke($module, ['term' => self::FOLDER]);
	}

	private function isFiled(int $uriId, int $uid): bool
	{
		return DI::dba()->exists('category-view', ['uri-id' => $uriId, 'uid' => $uid, 'type' => Category::FILE, 'name' => self::FOLDER]);
	}

	private function logIn(int $uid): void
	{
		DI::session()->set('authenticated', true);
		DI::session()->set('uid', $uid);
	}
}
