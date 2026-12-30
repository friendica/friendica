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
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\User;
use Friendica\Module\ActivityPub\Objects;
use Friendica\Module\Api\Friendica\Activity;
use Friendica\Module\Api\Friendica\Statuses\DislikedBy;
use Friendica\Module\Api\Mastodon\Statuses;
use Friendica\Module\Api\Mastodon\Statuses\Bookmark;
use Friendica\Module\Api\Mastodon\Statuses\Card;
use Friendica\Module\Api\Mastodon\Statuses\Context;
use Friendica\Module\Api\Mastodon\Statuses\FavouritedBy;
use Friendica\Module\Api\Mastodon\Statuses\Quotes;
use Friendica\Module\Api\Mastodon\Statuses\Reactions;
use Friendica\Module\Api\Mastodon\Statuses\RebloggedBy;
use Friendica\Module\Api\Mastodon\Statuses\Source;
use Friendica\Module\Api\Mastodon\Statuses\Unbookmark;
use Friendica\Module\Api\Twitter\Favorites\Create;
use Friendica\Module\Api\Twitter\Favorites\Destroy as FavoritesDestroy;
use Friendica\Module\Api\Twitter\Statuses\Destroy;
use Friendica\Module\Api\Twitter\Statuses\Retweet;
use Friendica\Module\Api\Twitter\Statuses\Update;
use Friendica\Module\Debug\ItemBody;
use Friendica\Module\Post\Share;
use Friendica\Network\HTTPException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Protocol\ActivityPub\Transmitter;
use Friendica\Security\BasicAuth;
use Friendica\Test\FixtureTestCase;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The content of a deleted post stays in the database until it expires, but nobody may read it anymore.
 */
class DeletedPostTest extends FixtureTestCase
{
	private const OWNER = 1042;

	private const POST  = 20001;
	private const QUOTE = 20099;

	private const BODY = 'text of the deleted post';

	protected function setUp(): void
	{
		parent::setUp();

		$row = DI::dba()->selectFirst('post-user', [], ['uri-id' => self::POST, 'uid' => self::OWNER]);
		unset($row['id']);
		if (!DI::dba()->exists('post-user', ['uri-id' => self::POST, 'uid' => 0])) {
			DI::dba()->insert('post-user', array_merge($row, ['uid' => 0, 'contact-id' => $row['author-id'], 'origin' => false]));
		}
		DI::dba()->update('post-user', ['origin' => true], ['uri-id' => self::POST, 'uid' => self::OWNER]);
		DI::dba()->update('post-content', ['body' => self::BODY, 'raw-body' => self::BODY], ['uri-id' => self::POST]);

		DI::dba()->insert('item-uri', ['id' => self::QUOTE, 'uri' => 'https://friendica.local/objects/quote', 'guid' => 'quote']);
		$post = DI::dba()->selectFirst('post', [], ['uri-id' => self::POST]);
		DI::dba()->insert('post', array_merge($post, ['uri-id' => self::QUOTE, 'parent-uri-id' => self::QUOTE, 'thr-parent-id' => self::QUOTE]));
		$thread = DI::dba()->selectFirst('post-thread', [], ['uri-id' => self::POST]);
		DI::dba()->insert('post-thread', array_merge($thread, ['uri-id' => self::QUOTE]));
		DI::dba()->insert('post-content', ['uri-id' => self::QUOTE, 'body' => 'quoting', 'raw-body' => 'quoting']);
		DI::dba()->insert('post-quote', ['uri-id' => self::QUOTE, 'quote-uri-id' => self::POST]);
		DI::dba()->insert('post-user', array_merge($row, ['uri-id' => self::QUOTE, 'parent-uri-id' => self::QUOTE, 'thr-parent-id' => self::QUOTE, 'uid' => 0, 'contact-id' => $row['author-id'], 'origin' => false]));

		DI::session()->clear();
	}

	protected function tearDown(): void
	{
		unset($_SERVER['HTTP_ACCEPT']);
		DI::session()->clear();

		parent::tearDown();
	}

	private function deletePost(): void
	{
		DI::dba()->update('post', ['deleted' => true], ['uri-id' => self::POST]);
		DI::dba()->update('post-user', ['deleted' => true], ['uri-id' => self::POST]);
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function dataReaders(): array
	{
		return [
			'guest' => [0],
			'owner' => [self::OWNER],
		];
	}

	#[DataProvider('dataReaders')]
	public function testMastodonStatusOfDeletedPostIsNotFound(int $uid): void
	{
		self::assertStringContainsString(self::BODY, (string) DI::mstdnStatus()->createFromUriId(self::POST, $uid)->toArray()['content']);

		$this->deletePost();
		$this->expectException(NotFoundException::class);

		DI::mstdnStatus()->createFromUriId(self::POST, $uid);
	}

	#[DataProvider('dataReaders')]
	public function testTwitterStatusOfDeletedPostIsNotFound(int $uid): void
	{
		self::assertSame(self::POST, DI::twitterStatus()->createFromUriId(self::POST, $uid)->toArray()['id']);

		$this->deletePost();
		$this->expectException(NotFoundException::class);

		DI::twitterStatus()->createFromUriId(self::POST, $uid);
	}

	public function testTwitterStatusByItemIdOfDeletedPostIsNotFound(): void
	{
		$id = Post::selectFirst(['id'], ['uri-id' => self::POST, 'uid' => self::OWNER])['id'];
		$this->deletePost();

		$this->expectException(NotFoundException::class);

		DI::twitterStatus()->createFromItemId($id, self::OWNER);
	}

	public function testTwitterUserSkipsDeletedPost(): void
	{
		$author = Post::selectFirstPost(['author-id'], ['uri-id' => self::POST])['author-id'];
		DI::dba()->update('post', ['deleted' => true], ['`author-id` = ? AND `uri-id` != ?', $author, self::POST]);

		$user = DI::twitterUser()->createFromContactId($author, self::OWNER, false)->toArray();

		self::assertSame(self::POST, $user['status']['id']);
	}

	public function testQuoteDoesNotContainDeletedPost(): void
	{
		self::assertStringContainsString(self::BODY, json_encode(DI::mstdnStatus()->createFromUriId(self::QUOTE)));

		$this->deletePost();

		$status = json_encode(DI::mstdnStatus()->createFromUriId(self::QUOTE));
		self::assertStringContainsString('quoting', $status);
		self::assertStringNotContainsString(self::BODY, $status);
	}

	public function testSharedPostHelpersIgnoreDeletedPost(): void
	{
		$item = Post::selectFirst(Item::DELIVER_FIELDLIST, ['uri-id' => self::QUOTE, 'uid' => 0]);

		self::assertSame(self::POST, DI::contentItem()->getSharedPost($item, ['uri-id'])['post']['uri-id']);
		self::assertStringContainsString(self::BODY, DI::contentItem()->addSharedPost($item));

		$this->deletePost();

		self::assertSame([], DI::contentItem()->getSharedPost($item, ['uri-id']));
		self::assertSame('quoting', DI::contentItem()->addSharedPost($item));
	}

	public function testPollOfDeletedPostIsNotFound(): void
	{
		DI::dba()->insert('post-question', ['uri-id' => self::POST, 'multiple' => false, 'voters' => 0]);
		$id = (int) DI::dba()->lastInsertId();
		DI::dba()->insert('post-question-option', ['id' => 0, 'uri-id' => self::POST, 'name' => 'option', 'replies' => 0]);

		self::assertSame('option', DI::mstdnPoll()->createFromId($id)->toArray()['options'][0]['title']);

		$this->deletePost();
		$this->expectException(NotFoundException::class);

		DI::mstdnPoll()->createFromId($id);
	}

	public function testDeletedPostIsNotFetchedForConversation(): void
	{
		$provider = DI::getDice()->create(ConversationDataProvider::class);
		self::assertNotNull($provider->fetchItemByUriId(self::POST, self::OWNER));

		$this->deletePost();

		self::assertNull($provider->fetchItemByUriId(self::POST, self::OWNER));
	}

	public function testDeletedPostIsNotStoredForAnotherUser(): void
	{
		$this->deletePost();
		DI::dba()->delete('post-user', ['uri-id' => self::POST, 'uid' => self::OWNER]);

		self::assertSame(0, Item::storeForUserByUriId(self::POST, self::OWNER, ['post-reason' => Item::PR_ACTIVITY]));
		self::assertFalse(Post::exists(['uri-id' => self::POST, 'uid' => self::OWNER]));
	}

	/**
	 * @return array<string, array{class-string<BaseModule>, array<string, int|string>, array<string, int|string>, bool, int}>
	 */
	public static function dataModules(): array
	{
		$parameters = ['id' => self::POST];

		return [
			'bookmark'       => [Bookmark::class, $parameters, $parameters, true, 404],
			'card'           => [Card::class, $parameters, [], true, 404],
			'context'        => [Context::class, $parameters, [], true, 404],
			'disliked by'    => [DislikedBy::class, $parameters, [], true, 404],
			'favourited by'  => [FavouritedBy::class, $parameters, [], true, 404],
			'quotes'         => [Quotes::class, $parameters, [], true, 404],
			'reactions'      => [Reactions::class, $parameters, [], true, 404],
			'reblogged by'   => [RebloggedBy::class, $parameters, [], true, 404],
			'source'         => [Source::class, $parameters, [], true, 404],
			'unbookmark'     => [Unbookmark::class, $parameters, $parameters, true, 404],
			'quote'          => [Statuses::class, [], ['status' => 'new', 'quote_id' => self::POST], true, 404],
			'reply'          => [Statuses::class, [], ['status' => 'new', 'in_reply_to_id' => self::POST], true, 404],
			'activity'       => [Activity::class, ['verb' => 'like'], $parameters, true, 400],
			'twitter like'   => [Create::class, [], $parameters, true, 400],
			'twitter unlike' => [FavoritesDestroy::class, [], $parameters, true, 400],
			'twitter delete' => [Destroy::class, [], $parameters, true, 400],
			'twitter reply'  => [Update::class, [], ['status' => 'new', 'in_reply_to_status_id' => self::POST], true, 400],
			'retweet'        => [Retweet::class, $parameters, $parameters, true, 403],
			'body'           => [ItemBody::class, ['item' => self::POST], [], false, 404],
		];
	}

	/**
	 * @param class-string<BaseModule> $class
	 */
	#[DataProvider('dataModules')]
	public function testModuleRejectsDeletedPost(string $class, array $parameters, array $request, bool $api, int $expected): void
	{
		$this->deletePost();

		self::assertSame($expected, $this->requestModule($class, $parameters, $request, $api)[0]);
	}

	public function testDeletedPostCannotBeEdited(): void
	{
		$owner = User::getOwnerDataById(self::OWNER);
		DI::dba()->update('post-user', ['author-id' => Contact::getPublicIdByUserId(self::OWNER), 'contact-id' => $owner['id']], ['uri-id' => self::POST, 'uid' => self::OWNER]);
		$this->deletePost();

		self::assertSame(404, $this->requestModule(Statuses::class, ['id' => self::POST], [], true, Router::PUT)[0]);
		self::assertSame(self::BODY, DI::dba()->selectFirst('post-content', ['body'], ['uri-id' => self::POST])['body']);
	}

	public function testShareRejectsDeletedPost(): void
	{
		$id = Post::selectFirst(['id'], ['uri-id' => self::POST, 'uid' => 0])['id'];
		self::assertSame(200, $this->requestModule(Share::class, ['post_id' => $id], [], false)[0]);

		$this->deletePost();

		self::assertSame(404, $this->requestModule(Share::class, ['post_id' => $id], [], false)[0]);
	}

	/**
	 * @return array<string, array{array<string, string>}>
	 */
	public static function dataObjectParameters(): array
	{
		return [
			'object'   => [[]],
			'activity' => [['activity' => 'Create']],
		];
	}

	/**
	 * @param array<string, string> $parameters
	 */
	#[DataProvider('dataObjectParameters')]
	public function testObjectOfDeletedPostIsATombstoneWithFilledCache(array $parameters): void
	{
		$item = Post::selectFirst(['id', 'guid'], ['uri-id' => self::POST, 'origin' => true]);
		foreach ([true, false] as $objectMode) {
			self::assertStringContainsString(self::BODY, json_encode(Transmitter::createCachedActivityFromItem($item['id'], true, $objectMode)));
		}

		$this->deletePost();
		$_SERVER['HTTP_ACCEPT'] = 'application/activity+json';

		[$status, $body] = $this->requestModule(Objects::class, $parameters + ['guid' => $item['guid']], [], false);

		self::assertSame(410, $status);
		self::assertStringContainsString('Tombstone', $body);
		self::assertStringNotContainsString(self::BODY, $body);
	}

	/**
	 * @param class-string<BaseModule> $class
	 *
	 * @return array{int, string}
	 */
	private function requestModule(string $class, array $parameters, array $request, bool $api, ?string $method = null): array
	{
		$method ??= $request === [] ? Router::GET : Router::POST;
		$this->useHttpMethod($method);

		if ($api) {
			BasicAuth::setCurrentUserID(self::OWNER);
			$parameters += ['extension' => 'json'];
		} else {
			DI::session()->set('authenticated', true);
			DI::session()->set('uid', self::OWNER);
		}

		try {
			$response = DI::getDice()->create($class, [[], $parameters])->handleRequest((new ServerRequest(strtoupper($method), 'https://friendica.local/'))->withParsedBody($request));
		} catch (EarlyExitException $exit) {
			$response = $exit->getResponse();
		} catch (HTTPException $exception) {
			return [$exception->getCode(), $exception->getMessage()];
		} finally {
			BasicAuth::setCurrentUserID();
		}

		return [$response->getStatusCode(), (string) $response->getBody()];
	}
}
