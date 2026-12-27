<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Content\Conversation\ConversationDataProvider;
use Friendica\Core\EarlyExitException;
use Friendica\Core\Renderer;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Post\UserNotification;
use Friendica\Model\Verb;
use Friendica\Module\Api\Friendica\Activity as ActivityModule;
use Friendica\Module\Api\Friendica\Statuses\Dislike;
use Friendica\Module\Api\Friendica\Statuses\Undislike;
use Friendica\Module\Api\Mastodon\Statuses\Card;
use Friendica\Module\Api\Mastodon\Statuses\Favourite;
use Friendica\Module\Api\Mastodon\Statuses\FavouritedBy;
use Friendica\Module\Api\Mastodon\Statuses\Mute;
use Friendica\Module\Api\Mastodon\Statuses\Pin;
use Friendica\Module\Api\Mastodon\Statuses\Reblog;
use Friendica\Module\Api\Mastodon\Statuses\RebloggedBy;
use Friendica\Module\Api\Mastodon\Statuses\Source;
use Friendica\Module\Api\Twitter\Favorites\Create as FavoritesCreate;
use Friendica\Module\Api\Twitter\Favorites\Destroy as FavoritesDestroy;
use Friendica\Module\Api\Twitter\Statuses\Destroy;
use Friendica\Module\Api\Twitter\Statuses\Mentions;
use Friendica\Module\Api\Twitter\Statuses\Update;
use Friendica\Module\Debug\ItemBody;
use Friendica\Module\Item\Language;
use Friendica\Module\Item\Searchtext;
use Friendica\Module\Privacy\PermissionTooltip;
use Friendica\Network\HTTPException\BadRequestException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Protocol\Activity;
use Friendica\Protocol\DFRN;
use Friendica\Render\FriendicaSmartyEngine;
use Friendica\Security\BasicAuth;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A private comment in a public thread is stored for its recipient and as a shared copy with uid = 0.
 */
class PrivateCopyTest extends FixtureTestCase
{
	private const OWNER = 1042;
	private const OTHER = 1043;

	private const OTHER_CONTACT = 3043;

	private const THREAD  = 20001;
	private const COMMENT = 20002;
	private const SHARE   = 20099;

	private string $body;

	protected function setUp(): void
	{
		parent::setUp();

		foreach ([self::THREAD, self::COMMENT] as $uriId) {
			if (!DI::dba()->exists('post-user', ['uri-id' => $uriId, 'uid' => 0])) {
				$row = DI::dba()->selectFirst('post-user', [], ['uri-id' => $uriId, 'uid' => self::OWNER]);
				unset($row['id']);
				$row['uid']        = 0;
				$row['contact-id'] = $row['author-id'];
				DI::dba()->insert('post-user', $row);
			}
		}

		$user = DI::dba()->selectFirst('user', [], ['uid' => self::OWNER]);
		DI::dba()->insert('user', array_merge($user, ['uid' => self::OTHER, 'username' => 'Other contact', 'nickname' => 'othercontact', 'guid' => '43']));
		$self = DI::dba()->selectFirst('contact', [], ['id' => self::OTHER_CONTACT]);
		unset($self['id']);
		DI::dba()->insert('contact', array_merge($self, ['uid' => self::OTHER, 'self' => true]));

		DI::dba()->update('post-user', ['private' => Item::PRIVATE], ['uri-id' => self::COMMENT]);
		DI::dba()->update('post-content', ['language' => '{"en":0.9}'], ['uri-id' => [self::THREAD, self::COMMENT]]);

		$this->body = Post::selectFirst(['body'], ['uri-id' => self::COMMENT, 'uid' => self::OWNER])['body'];
		self::assertTrue(Post::exists(['uri-id' => self::COMMENT, 'uid' => 0, 'private' => Item::PRIVATE]));

		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		DI::session()->clear();

		parent::tearDown();
	}

	public function testRecipientCanReadPrivateComment(): void
	{
		self::assertSame((string) self::COMMENT, DI::mstdnStatus()->createFromUriId(self::COMMENT, self::OWNER)->toArray()['id']);
		self::assertSame(self::COMMENT, DI::twitterStatus()->createFromUriId(self::COMMENT, self::OWNER)->toArray()['id']);
	}

	public function testPublicPostStaysReadable(): void
	{
		self::assertSame((string) self::THREAD, DI::mstdnStatus()->createFromUriId(self::THREAD)->toArray()['id']);
	}

	public function testAnonymousCanNotReadPrivateCommentViaMastodonApi(): void
	{
		$this->expectException(NotFoundException::class);

		DI::mstdnStatus()->createFromUriId(self::COMMENT);
	}

	public function testOtherUserCanNotReadPrivateCommentViaMastodonApi(): void
	{
		$this->expectException(NotFoundException::class);

		DI::mstdnStatus()->createFromUriId(self::COMMENT, self::OTHER);
	}

	public function testOtherUserCanNotReadPrivateCommentViaTwitterApi(): void
	{
		$this->expectException(NotFoundException::class);

		DI::twitterStatus()->createFromUriId(self::COMMENT, self::OTHER);
	}

	public function testConversationFeedOmitsPrivateComment(): void
	{
		self::assertNotEmpty($this->body);

		$feed = DFRN::itemFeed(self::THREAD, 0, true);

		self::assertStringContainsString('<entry', $feed);
		self::assertStringNotContainsString($this->body, $feed);
	}

	public function testQuotedPrivateCommentIsOnlyReturnedToRecipient(): void
	{
		$quote = ['uri-id' => self::THREAD, 'quote-uri-id' => self::COMMENT, 'body' => 'quote'];

		self::assertSame(self::COMMENT, DI::contentItem()->getSharedPost($quote + ['uid' => self::OWNER], ['uri-id'])['post']['uri-id']);
		self::assertSame([], DI::contentItem()->getSharedPost($quote + ['uid' => self::OTHER], ['uri-id']));
		self::assertSame([], DI::contentItem()->getSharedPost($quote + ['uid' => 0], ['uri-id']));
	}

	/**
	 * @return array<string, array{class-string<BaseModule>, string}>
	 */
	public static function dataItemModules(): array
	{
		return [
			'body'       => [ItemBody::class, 'item'],
			'language'   => [Language::class, 'id'],
			'searchtext' => [Searchtext::class, 'id'],
		];
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	#[DataProvider('dataItemModules')]
	public function testRecipientCanOpenItemModule(string $class, string $parameter): void
	{
		self::assertSame(200, $this->requestModule($class, [$parameter => self::COMMENT], self::OWNER));
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	#[DataProvider('dataItemModules')]
	public function testOtherUserCanNotOpenItemModule(string $class, string $parameter): void
	{
		self::assertSame(200, $this->requestModule($class, [$parameter => self::THREAD], self::OTHER));

		$this->expectException(NotFoundException::class);

		$this->requestModule($class, [$parameter => self::COMMENT], self::OTHER);
	}

	public function testOtherUserCanNotSeeReceiversOfPrivateComment(): void
	{
		$id = Post::selectFirst(['id'], ['uri-id' => self::COMMENT, 'uid' => 0])['id'];

		$this->expectException(NotFoundException::class);

		$this->requestModule(PermissionTooltip::class, ['type' => 'item', 'id' => $id], self::OTHER);
	}

	public function testRecipientGetsPrivateCommentAsMention(): void
	{
		DI::dba()->insert('post-user-notification', ['uri-id' => self::COMMENT, 'uid' => self::OWNER, 'notification-type' => UserNotification::TYPE_DIRECT_COMMENT]);

		self::assertSame([self::COMMENT], array_column($this->requestApi(Mentions::class, [], self::OWNER), 'id'));
	}

	public function testOriginalIsOnlySelectedForRecipient(): void
	{
		$condition = ['uri-id' => self::COMMENT, 'uid' => [0, self::OTHER]];

		self::assertEmpty(Post::selectOriginal(['uri-id'], $condition));
		self::assertEmpty(Post::selectOriginalForUser(self::OTHER, ['uri-id'], $condition));
		self::assertSame(self::OWNER, Post::selectOriginal(['uid'], ['uri-id' => self::COMMENT, 'uid' => [0, self::OWNER]])['uid']);
	}

	public function testSharedOriginalIsOnlySelectedForRecipient(): void
	{
		DI::dba()->insert('item-uri', ['id' => self::SHARE, 'uri' => 'https://friendica.local/objects/share', 'guid' => 'share']);
		$row = DI::dba()->selectFirst('post-user', [], ['uri-id' => self::THREAD, 'uid' => 0]);
		unset($row['id']);
		DI::dba()->insert('post-user', array_merge($row, [
			'uri-id'        => self::SHARE,
			'thr-parent-id' => self::COMMENT,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'vid'           => Verb::getID(Activity::ANNOUNCE),
		]));

		self::assertEmpty(Post::selectOriginal(['uri-id'], ['uri-id' => self::SHARE, 'uid' => [0, self::OTHER]]));
		self::assertEmpty(Post::selectOriginalForUser(self::OTHER, ['uri-id'], ['uri-id' => self::SHARE, 'uid' => [0, self::OTHER]]));
		self::assertSame(self::COMMENT, Post::selectOriginalForUser(self::OWNER, ['uri-id'], ['uri-id' => self::SHARE, 'uid' => [0, self::OWNER]])['uri-id']);
	}

	public function testConversationItemIsOnlyFetchedForRecipient(): void
	{
		$provider = DI::getDice()->create(ConversationDataProvider::class);

		self::assertSame(self::OWNER, $provider->fetchItemByUriId(self::COMMENT, self::OWNER)['uid']);
		self::assertNull($provider->fetchItemByUriId(self::COMMENT, self::OTHER));
		self::assertNull($provider->fetchItemByUriId(self::COMMENT, 0));
	}

	public function testConversationIsOnlyBuiltForRecipient(): void
	{
		Renderer::registerTemplateEngine(FriendicaSmartyEngine::class);
		DI::dba()->update('post-user', ['private' => Item::PRIVATE], ['uri-id' => self::THREAD]);

		$provider = DI::getDice()->create(ConversationDataProvider::class);

		foreach ([self::THREAD, self::COMMENT] as $uriId) {
			$item = Post::selectFirst(Item::DISPLAY_FIELDLIST, ['uri-id' => $uriId, 'uid' => 0]);

			self::assertNotNull($provider->getRootTemplateDataFromItem($item, self::OWNER));
			self::assertNull($provider->getRootTemplateDataFromItem($item, self::OTHER));
			self::assertNull($provider->getRootTemplateDataFromItem($item, 0));
		}
	}

	/**
	 * @return array<string, array{class-string<BaseModule>, array<string, string>, array<string, int|string>}>
	 */
	public static function dataActionModules(): array
	{
		return [
			'favorite'   => [FavoritesCreate::class, [], ['id' => self::COMMENT]],
			'unfavorite' => [FavoritesDestroy::class, [], ['id' => self::COMMENT]],
			'activity'   => [ActivityModule::class, ['verb' => 'like'], ['id' => self::COMMENT]],
			'delete'     => [Destroy::class, [], ['id' => self::COMMENT]],
			'reply'      => [Update::class, [], ['status' => 'reply', 'in_reply_to_status_id' => self::COMMENT]],
		];
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	#[DataProvider('dataActionModules')]
	public function testOtherUserCanNotActOnPrivateComment(string $class, array $parameters, array $request): void
	{
		$this->expectException(BadRequestException::class);
		$this->expectExceptionMessage('Item id not found');

		$this->requestApi($class, $parameters, self::OTHER, $request);
	}

	/**
	 * @return array<string, array{class-string<BaseModule>}>
	 */
	public static function dataStatusActionModules(): array
	{
		return [
			'dislike'   => [Dislike::class],
			'undislike' => [Undislike::class],
			'favourite' => [Favourite::class],
			'mute'      => [Mute::class],
			'pin'       => [Pin::class],
			'reblog'    => [Reblog::class],
		];
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	#[DataProvider('dataStatusActionModules')]
	public function testStatusActionReturnsNotFoundForOtherUser(string $class): void
	{
		try {
			$this->requestApi($class, ['id' => self::COMMENT], self::OTHER, ['id' => self::COMMENT]);
			self::fail('Expected an error response');
		} catch (EarlyExitException $exit) {
			self::assertSame(404, $exit->getResponse()->getStatusCode());
		}
	}

	/**
	 * @return array<string, array{class-string<BaseModule>}>
	 */
	public static function dataStatusDetailModules(): array
	{
		return [
			'card'          => [Card::class],
			'favourited by' => [FavouritedBy::class],
			'reblogged by'  => [RebloggedBy::class],
			'source'        => [Source::class],
		];
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	#[DataProvider('dataStatusDetailModules')]
	public function testStatusDetailsAreOnlyReturnedToRecipient(string $class): void
	{
		foreach ([self::OWNER => 200, self::OTHER => 404] as $uid => $expected) {
			try {
				$this->requestApi($class, ['id' => self::COMMENT], $uid);
				self::fail('Expected an early exit');
			} catch (EarlyExitException $exit) {
				self::assertSame($expected, $exit->getResponse()->getStatusCode());
			} catch (NotFoundException) {
				self::assertSame($expected, 404);
			}
		}
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	private function requestApi(string $class, array $parameters, int $uid, array $request = []): array
	{
		$this->useHttpMethod($request === [] ? Router::GET : Router::POST);
		BasicAuth::setCurrentUserID($uid);

		try {
			$module   = DI::getDice()->create($class, [[], $parameters + ['extension' => 'json']]);
			$response = $module->handleRequest((new ServerRequest($request === [] ? 'GET' : 'POST', 'https://friendica.local/'))->withParsedBody($request));

			return json_decode((string) $response->getBody(), true);
		} finally {
			BasicAuth::setCurrentUserID();
		}
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	private function requestModule(string $class, array $parameters, int $uid): int
	{
		$this->useHttpMethod(Router::GET);

		DI::session()->set('authenticated', true);
		DI::session()->set('uid', $uid);

		$module = DI::getDice()->create($class, [[], $parameters]);

		try {
			return $module->handleRequest(new ServerRequest('GET', 'https://friendica.local/'))->getStatusCode();
		} catch (EarlyExitException $exit) {
			return $exit->getResponse()->getStatusCode();
		}
	}
}
