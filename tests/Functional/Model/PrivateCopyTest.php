<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Model;

use Friendica\App\Router;
use Friendica\BaseModule;
use Friendica\Core\EarlyExitException;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Module\Debug\ItemBody;
use Friendica\Module\Item\Language;
use Friendica\Module\Item\Searchtext;
use Friendica\Module\Privacy\PermissionTooltip;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Protocol\DFRN;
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

	private const THREAD  = 20001;
	private const COMMENT = 20002;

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
