<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Content;

use Friendica\Core\Storage\Type\Database;
use Friendica\DI;
use Friendica\Model\Attach;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Test\ApiTestCase;

/** Verifies that the files of a post get the same permissions as the post, even when a mention changes them. */
class ItemFilePermissionsTest extends ApiTestCase
{
	// Contacts of the user in the fixture
	private const FRIEND = 3044;
	private const MUTUAL = 3046;
	private const SELF   = '<' . self::SELF_USER['cid'] . '>';

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('storage', 'name', Database::NAME);
	}

	public function testPrivateMentionRestrictsTheFile(): void
	{
		$file = $this->storeFile();
		$post = $this->finalizePost($file, '@!friendcontact hello');

		self::assertSame([Item::PRIVATE, '<' . self::FRIEND . '>'], [$post['private'], $post['allow_cid']]);
		self::assertSame($this->permissions('<' . self::FRIEND . '>'), $this->permissionsOf($file));
	}

	public function testPrivateMentionReplacesOtherPermissions(): void
	{
		$file = $this->storeFile();
		$this->finalizePost($file, '@!friendcontact hello', $this->permissions('<' . self::MUTUAL . '>') + ['private' => Item::PRIVATE]);

		self::assertSame($this->permissions('<' . self::FRIEND . '>'), $this->permissionsOf($file));
	}

	public function testUnknownPrivateMentionRestrictsTheFileToTheUser(): void
	{
		$file = $this->storeFile();
		$this->finalizePost($file, '@!nobody hello');

		self::assertSame($this->permissions(self::SELF), $this->permissionsOf($file));
	}

	public function testPrivateGroupRestrictsTheFile(): void
	{
		DI::dba()->update('contact', ['contact-type' => Contact::TYPE_COMMUNITY, 'prv' => true], ['nurl' => 'http://friendica.local/profile/mutualcontact']);

		$file = $this->storeFile();
		$post = $this->finalizePost($file, '@mutualcontact hello');

		self::assertSame([Item::PRIVATE, '<' . self::MUTUAL . '>'], [$post['private'], $post['allow_cid']]);
		self::assertSame($this->permissions($post['allow_cid'], $post['allow_gid']), $this->permissionsOf($file));
	}

	public function testPublicGroupDoesNotOpenTheFile(): void
	{
		DI::dba()->update('contact', ['contact-type' => Contact::TYPE_COMMUNITY], ['nurl' => 'http://friendica.local/profile/mutualcontact']);

		$file = $this->storeFile();
		$post = $this->finalizePost($file, '!mutualcontact hello', $this->permissions('<' . self::FRIEND . '>') + ['private' => Item::PRIVATE]);

		self::assertSame([Item::UNLISTED, ''], [$post['private'], $post['allow_cid']]);
		self::assertSame($this->permissions('<' . self::FRIEND . '>'), $this->permissionsOf($file));
	}

	public function testNormalMentionKeepsTheFilePublic(): void
	{
		$file = $this->storeFile();
		$this->finalizePost($file, '@friendcontact hello');

		self::assertSame($this->permissions(), $this->permissionsOf($file));
	}

	public function testEditedPostKeepsItsPermissions(): void
	{
		$file   = $this->storeFile();
		$stored = $this->permissions() + ['private' => Item::PUBLIC];
		$this->finalizePost($file, '@!friendcontact hello', $stored + ['edit' => $stored]);

		self::assertSame($this->permissions(), $this->permissionsOf($file));
	}

	public function testPreviewDoesNotChangeTheFile(): void
	{
		$file = $this->storeFile();
		$this->finalizePost($file, '@!friendcontact hello', [], true);

		self::assertSame($this->permissions(self::SELF), $this->permissionsOf($file));
	}

	/** Runs the steps of a new post from the web, by default it is public */
	private function finalizePost(int $file, string $text, array $fields = [], bool $preview = false): array
	{
		$post = DI::contentItem()->initializePost($fields + $this->permissions() + ['uid' => self::SELF_USER['uid'], 'private' => Item::PUBLIC]);

		return DI::contentItem()->finalizePost(['body' => $text . ' [attachment]' . DI::baseUrl() . '/attach/' . $file . '[/attachment]'] + $post, $preview);
	}

	private function storeFile(): int
	{
		$id = Attach::store('content', self::SELF_USER['uid'], 'fixture.txt', 'text/plain', null, self::SELF);
		self::assertIsInt($id);

		return $id;
	}

	/** @return array{allow_cid: string, allow_gid: string, deny_cid: string, deny_gid: string} */
	private function permissions(string $allowCid = '', string $allowGid = ''): array
	{
		return ['allow_cid' => $allowCid, 'allow_gid' => $allowGid, 'deny_cid' => '', 'deny_gid' => ''];
	}

	private function permissionsOf(int $file): array
	{
		return Attach::selectFirst(['allow_cid', 'allow_gid', 'deny_cid', 'deny_gid'], ['id' => $file]);
	}
}
