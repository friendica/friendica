<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Module\Api\Mastodon;

use Friendica\App\Router;
use Friendica\Core\EarlyExitException;
use Friendica\Core\Protocol;
use Friendica\Core\Storage\Type\Database;
use Friendica\DI;
use Friendica\Model\Attach;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Photo;
use Friendica\Model\Post;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\Api\Mastodon\Statuses;
use Friendica\Protocol\Activity;
use Friendica\Test\ApiTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/** Verifies that the files of a private comment aren't public. */
class CommentFilesTest extends ApiTestCase
{
	// Contacts of the user, the value is the id and the key the nick in the fixture
	private const CONTACTS = ['friendcontact' => 3044, 'mutualcontact' => 3046];
	private const CIRCLE   = '<1>';

	private const PUBLIC_FRIENDCONTACT = 3045;

	protected function setUp(): void
	{
		parent::setUp();

		DI::config()->set('storage', 'name', Database::NAME);
	}

	/** @return array<string, array{string}> */
	public static function ways(): array
	{
		return ['API' => ['comment'], 'changed via API' => ['commentAndChange'], 'web' => ['commentOnTheWeb']];
	}

	#[DataProvider('ways')]
	public function testFileIsRestrictedToTheAuthorOfAReceivedPost(string $way): void
	{
		$file = $this->storeFile();
		$this->$way($this->insertPost('friendcontact'), $file);

		self::assertSame($this->permissions('<' . self::CONTACTS['friendcontact'] . '>'), $this->permissionsOf($file));
		self::assertFalse($this->isReadableFor($file, 0));
		self::assertFalse($this->isReadableFor($file, self::CONTACTS['mutualcontact']));
		self::assertTrue($this->isReadableFor($file, self::CONTACTS['friendcontact']));
	}

	#[DataProvider('ways')]
	public function testFileOfAnAnswerInAnOwnThreadIsRestrictedToTheAuthorOfTheAnsweredComment(string $way): void
	{
		$thread = $this->insertPost('selfcontact', ['allow_gid' => self::CIRCLE, 'origin' => true]);
		$answer = $this->insertPost('friendcontact', ['thr-parent' => $thread['uri'], 'gravity' => Item::GRAVITY_COMMENT]);
		self::assertSame('', $answer['allow_cid'] . $answer['allow_gid'], 'A received answer has no permissions.');

		$file = $this->storeFile();
		$this->$way($answer, $file);

		self::assertSame($this->permissions('<' . self::CONTACTS['friendcontact'] . '>'), $this->permissionsOf($file));
	}

	#[DataProvider('ways')]
	public function testFileOfACommentOnTheOwnPostGetsItsPermissions(string $way): void
	{
		$file = $this->storeFile();
		$this->$way($this->insertPost('selfcontact', ['allow_gid' => self::CIRCLE, 'origin' => true]), $file);

		self::assertSame($this->permissions('', self::CIRCLE), $this->permissionsOf($file));
	}

	#[DataProvider('ways')]
	public function testFileOfAnAnswerToAPrivateCommentIsRestrictedToItsAuthor(string $way): void
	{
		$thread = $this->insertPost('mutualcontact', ['private' => Item::PUBLIC]);
		$answer = $this->insertPost('friendcontact', ['thr-parent' => $thread['uri'], 'gravity' => Item::GRAVITY_COMMENT]);
		self::assertSame([Item::PUBLIC, Item::PRIVATE], [$thread['private'], $answer['private']]);

		$file = $this->storeFile();
		$this->$way($answer, $file);

		self::assertSame($this->permissions('<' . self::CONTACTS['friendcontact'] . '>'), $this->permissionsOf($file));
	}

	#[DataProvider('ways')]
	public function testFileIsRestrictedToAFollowerTheUserDoesNotFollowBack(string $way): void
	{
		DI::dba()->update('contact', ['rel' => Contact::FOLLOWER], ['id' => self::CONTACTS['friendcontact']]);
		$post = $this->insertPost('friendcontact');
		self::assertSame(self::PUBLIC_FRIENDCONTACT, $post['contact-id'], 'The post is stored with the public contact.');

		$file = $this->storeFile();
		$this->$way($post, $file);

		self::assertSame($this->permissions('<' . self::CONTACTS['friendcontact'] . '>'), $this->permissionsOf($file));
	}

	#[DataProvider('ways')]
	public function testFileIsRestrictedToTheAuthorOfAPostFromAGroup(string $way): void
	{
		$post = $this->insertPost('friendcontact', ['owner-link' => DI::baseUrl() . '/profile/mutualcontact']);
		DI::dba()->update('post-user', ['contact-id' => self::CONTACTS['mutualcontact']], ['id' => $post['id']]);

		$file = $this->storeFile();
		$this->$way($post, $file);

		self::assertSame($this->permissions('<' . self::CONTACTS['friendcontact'] . '>'), $this->permissionsOf($file));
	}

	public function testFileIsRestrictedForAnAuthorWithoutAContactOfTheUser(): void
	{
		$post = $this->insertPost('friendcontact');
		DI::dba()->update('post-user', ['contact-id' => self::PUBLIC_FRIENDCONTACT], ['id' => $post['id']]);
		DI::dba()->delete('contact', ['id' => self::CONTACTS['friendcontact']]);

		$file = $this->storeFile();
		$this->comment($post, $file);

		self::assertSame($this->permissions('<' . self::PUBLIC_FRIENDCONTACT . '>'), $this->permissionsOf($file));
	}

	#[DataProvider('ways')]
	public function testFileOfAnAnswerToAnOwnCommentIsRestrictedToTheUser(string $way): void
	{
		$comment = $this->insertPost('selfcontact', ['thr-parent' => $this->insertPost('friendcontact')['uri'], 'gravity' => Item::GRAVITY_COMMENT, 'origin' => true]);
		$file    = $this->storeFile();
		$this->$way($comment, $file);

		self::assertSame($this->permissions('<' . self::SELF_USER['cid'] . '>'), $this->permissionsOf($file));
	}

	#[DataProvider('ways')]
	public function testFileOfAPublicCommentStaysPublic(string $way): void
	{
		$file = $this->storeFile();
		$this->$way($this->insertPost('friendcontact', ['private' => Item::PUBLIC]), $file, 'public');

		self::assertSame($this->permissions(), $this->permissionsOf($file));
		self::assertTrue($this->isReadableFor($file, 0));
	}

	public function testOwnPermissionsAreKept(): void
	{
		$file = $this->storeFile();
		$post = $this->permissions('<' . self::CONTACTS['mutualcontact'] . '>') + $this->postWithFile($file, $this->insertPost('friendcontact')['uri']);
		Attach::setPermissionFromBody($post);

		self::assertSame($this->permissions('<' . self::CONTACTS['mutualcontact'] . '>'), $this->permissionsOf($file));
	}

	public function testThreadOfAnotherUserIsIgnored(): void
	{
		$thread = $this->insertPost('friendcontact');
		DI::dba()->insert('user', ['uid' => 1043, 'nickname' => 'othercontact']);
		DI::dba()->update('post-user', ['uid' => 1043], ['id' => $thread['id']]);

		$file = $this->storeFile();
		Attach::setPermissionFromBody($this->permissions() + $this->postWithFile($file, $thread['uri']));

		self::assertSame($this->permissions('<' . self::SELF_USER['cid'] . '>'), $this->permissionsOf($file));
	}

	public function testFileOfAScheduledCommentIsRestricted(): void
	{
		$file = $this->storeFile();
		$this->request(Router::POST, [], $this->commentRequest($this->insertPost('friendcontact'), $file, 'private') + ['scheduled_at' => '2099-01-01T00:00:00Z']);

		self::assertSame($this->permissions('<' . self::CONTACTS['friendcontact'] . '>'), $this->permissionsOf($file));
	}

	public function testPhotoOfACommentKeepsItsBehavior(): void
	{
		DI::dba()->insert('photo', ['id' => 77, 'uid' => self::SELF_USER['uid'], 'resource-id' => 'fixture', 'type' => 'image/png', 'filename' => 'fixture.png', 'data' => '', 'allow_cid' => '<' . self::SELF_USER['cid'] . '>', 'allow_gid' => '', 'deny_cid' => '', 'deny_gid' => '', 'desc' => '']);

		$this->request(Router::POST, [], ['media_ids' => ['77']] + $this->commentRequest($this->insertPost('friendcontact'), 0, 'private'));

		self::assertSame('', Photo::selectFirst(['allow_cid'], ['id' => 77])['allow_cid']);
	}

	public function testPrivatePostWithoutPermissionsAndThreadIsRestrictedToTheUser(): void
	{
		$file = $this->storeFile();
		Attach::setPermissionFromBody($this->permissions() + $this->postWithFile($file));

		self::assertSame($this->permissions('<' . self::SELF_USER['cid'] . '>'), $this->permissionsOf($file));
	}

	/** @return array<string, mixed> a private post of the user without the permission fields */
	private function postWithFile(int $file, string $parentUri = ''): array
	{
		return ['uid' => self::SELF_USER['uid'], 'contact-id' => self::SELF_USER['cid'], 'private' => Item::PRIVATE, 'thr-parent' => $parentUri, 'body' => $this->attachmentCode($file)];
	}

	private function comment(array $parent, int $file, string $visibility = 'private'): void
	{
		$this->request(Router::POST, [], $this->commentRequest($parent, $file, $visibility));
	}

	private function commentAndChange(array $parent, int $file, string $visibility = 'private'): void
	{
		$id = $this->request(Router::POST, [], ['media_ids' => []] + $this->commentRequest($parent, $file, $visibility));
		$this->request(Router::PUT, ['id' => $id], ['status' => 'changed', 'media_ids' => ['attach:' . $file]]);
	}

	private function commentOnTheWeb(array $parent, int $file): void
	{
		$post = DI::contentItem()->initializePost(['uid' => self::SELF_USER['uid'], 'thr-parent' => $parent['uri'], 'gravity' => Item::GRAVITY_COMMENT]);
		$post = DI::contentItem()->getACL($post, $parent, []);
		DI::contentItem()->finalizePost(['body' => 'comment ' . $this->attachmentCode($file)] + $post, false);
	}

	/** @return array<string, mixed> */
	private function commentRequest(array $parent, int $file, string $visibility): array
	{
		return ['status' => 'comment', 'visibility' => $visibility, 'in_reply_to_id' => $parent['uri-id'], 'media_ids' => ['attach:' . $file]];
	}

	private function attachmentCode(int $file): string
	{
		return '[attachment]' . DI::baseUrl() . '/attach/' . $file . '[/attachment]';
	}

	/** Stores a post like it is received from another server, by default it is private */
	private function insertPost(string $nick, array $fields = []): array
	{
		static $number = 0;
		$number++;

		$id = Item::insert($fields + [
			'uid'         => self::SELF_USER['uid'],
			'uri'         => 'https://remote.example/objects/' . $number,
			'guid'        => 'remote-' . $number,
			'network'     => Protocol::ACTIVITYPUB,
			'protocol'    => 1,
			'direction'   => 1,
			'verb'        => Activity::POST,
			'gravity'     => Item::GRAVITY_PARENT,
			'author-link' => DI::baseUrl() . '/profile/' . $nick,
			'owner-link'  => DI::baseUrl() . '/profile/' . $nick,
			'private'     => Item::PRIVATE,
			'body'        => 'post ' . $number,
		]);
		self::assertGreaterThan(0, $id);

		return Post::selectFirst(Item::ITEM_FIELDLIST, ['id' => $id]);
	}

	private function storeFile(): int
	{
		$id = Attach::store('content', self::SELF_USER['uid'], 'fixture.txt', 'text/plain', null, '<' . self::SELF_USER['cid'] . '>');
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

	/** Checks the access of a visitor who is known as the given contact, 0 means nobody is logged in */
	private function isReadableFor(int $file, int $contactId): bool
	{
		DI::userSession()->clear();
		if ($contactId) {
			DI::userSession()->set('remote', [self::SELF_USER['uid'] => $contactId]);
		}

		return (bool) Attach::getByIdWithPermission($file);
	}

	/** @return int the uri-id of the status, 0 for a scheduled one */
	private function request(string $method, array $parameters, array $body): int
	{
		$this->useHttpMethod($method);

		// Modules and responses are shared by default, they would keep the content of the previous request
		$response = new ApiResponse(DI::l10n(), DI::args(), DI::logger(), DI::baseUrl(), DI::twitterUser());
		$module   = $this->dice->addRule(Statuses::class, ['shared' => false])->create(Statuses::class, [$response, [], $parameters]);

		try {
			$response = $module->handleRequest((new ServerRequest($method, DI::baseUrl() . '/api'))->withParsedBody($body));
		} catch (EarlyExitException $e) {
			$response = $e->getResponse();
		}
		self::assertSame(200, $response->getStatusCode(), (string) $response->getBody());
		$json = $this->toJson($response);

		return isset($json->uri) ? (int) $json->id : 0;
	}
}
