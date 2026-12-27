<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Navigation\Notifications\Factory;

use Friendica\BaseCollection;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Core\Protocol;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\ItemURI;
use Friendica\Model\Verb;
use Friendica\Navigation\Notifications\Factory\FormattedNotify;
use Friendica\Protocol\Activity;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;

final class FormattedNotifyTest extends FixtureTestCase
{
	private const UID                 = 1042;
	private const SELF_PUBLIC_CONTACT = 3048;
	/** Thread of "Friend contact" */
	private const THREAD_URI_ID = 20006;
	/** Post of "othercontact" */
	private const QUOTED_URI_ID = 20003;

	protected function setUp(): void
	{
		parent::setUp();

		DBA::update('post-thread', ['author-id' => 3045], ['uri-id' => self::THREAD_URI_ID]);
		DBA::delete('post-user', ['uid' => self::UID]);
	}

	/**
	 * @return array<string, array{verb: string, label: string, text: string}>
	 */
	public static function dataActivities(): array
	{
		return [
			'like'    => ['verb' => Activity::LIKE, 'label' => 'like', 'text' => "Self contact liked Friend contact's post"],
			'reshare' => ['verb' => Activity::ANNOUNCE, 'label' => 'share', 'text' => "Self contact shared Friend contact's post"],
		];
	}

	#[DataProvider('dataActivities')]
	public function testActivityIsNamedInEveryList(string $verb, string $label, string $text): void
	{
		$this->insertItem($verb, Item::GRAVITY_ACTIVITY, false);

		self::assertSame([[$label, $text]], $this->simplify($this->factory()->getPersonalList()));
		self::assertSame([[$label, $text]], $this->simplify($this->factory()->getNetworkList()));

		DBA::update('post-user', ['wall' => true], ['uid' => self::UID]);

		self::assertSame([[$label, $text]], $this->simplify($this->factory()->getHomeList()));
	}

	/**
	 * @return array<string, array{verb: string}>
	 */
	public static function dataTechnicalActivities(): array
	{
		return [
			'follow' => ['verb' => Activity::FOLLOW],
			'view'   => ['verb' => Activity::VIEW],
			'read'   => ['verb' => Activity::READ],
		];
	}

	#[DataProvider('dataTechnicalActivities')]
	public function testTechnicalActivityIsNotListed(string $verb): void
	{
		$this->insertItem(Activity::POST, Item::GRAVITY_COMMENT, false);
		$this->insertItem($verb, Item::GRAVITY_ACTIVITY, false);

		$expected = [['comment', "Self contact commented on Friend contact's post"]];

		self::assertSame($expected, $this->simplify($this->factory()->getPersonalList(true)));
		self::assertSame($expected, $this->simplify($this->factory()->getNetworkList(true)));

		DBA::update('post-user', ['wall' => true], ['uid' => self::UID]);

		self::assertSame($expected, $this->simplify($this->factory()->getHomeList(true)));
	}

	public function testOwnPostIsNotAComment(): void
	{
		$this->insertItem(Activity::POST, Item::GRAVITY_PARENT, true);

		self::assertSame([['post', DI::l10n()->t('%s created a new post', 'Self contact')]], $this->simplify($this->factory()->getHomeList()));
	}

	/**
	 * @return array<string, array{gravity: int, title: string, body: string, text: string}>
	 */
	public static function dataQuotes(): array
	{
		return [
			'quote post'            => ['gravity' => Item::GRAVITY_PARENT, 'title' => '', 'body' => 'My quote', 'text' => "Self contact quoted othercontact's post"],
			'quote in a comment'    => ['gravity' => Item::GRAVITY_COMMENT, 'title' => '', 'body' => 'My quote', 'text' => "Self contact quoted othercontact's post"],
			'quote with only title' => ['gravity' => Item::GRAVITY_PARENT, 'title' => 'My title', 'body' => '', 'text' => "Self contact quoted othercontact's post"],
			'quote without text'    => ['gravity' => Item::GRAVITY_PARENT, 'title' => '', 'body' => '', 'text' => "Self contact shared othercontact's post"],
		];
	}

	#[DataProvider('dataQuotes')]
	public function testQuoteNamesTheQuotedAuthor(int $gravity, string $title, string $body, string $text): void
	{
		$uriId = $this->insertItem(Activity::POST, $gravity, true);
		DBA::insert('post-content', ['uri-id' => $uriId, 'title' => $title, 'body' => $body]);
		DBA::insert('post-quote', ['uri-id' => $uriId, 'quote-uri-id' => self::QUOTED_URI_ID]);

		self::assertSame([['share', $text]], $this->simplify($this->factory()->getHomeList()));
	}

	public function testQuoteWithOnlyAnImageIsAQuote(): void
	{
		$uriId = $this->insertItem(Activity::POST, Item::GRAVITY_PARENT, true);
		DBA::insert('post-content', ['uri-id' => $uriId, 'title' => '', 'body' => '']);
		DBA::insert('post-quote', ['uri-id' => $uriId, 'quote-uri-id' => self::QUOTED_URI_ID]);
		DBA::insert('post-media', ['uri-id' => $uriId, 'url' => 'https://friendica.local/image.png', 'type' => PostMedia::TYPE_IMAGE]);

		self::assertSame([['share', "Self contact quoted othercontact's post"]], $this->simplify($this->factory()->getHomeList()));
	}

	public function testReshareOfACommentNamesTheAuthorOfTheComment(): void
	{
		$uriId = $this->insertItem(Activity::ANNOUNCE, Item::GRAVITY_ACTIVITY, false);
		DBA::update('post-user', ['thr-parent-id' => self::QUOTED_URI_ID], ['uri-id' => $uriId]);

		self::assertSame([['share', "Self contact shared othercontact's post"]], $this->simplify($this->factory()->getNetworkList()));
	}

	public function testQuoteOfAMissingPostFallsBackToThePostText(): void
	{
		$uriId = $this->insertItem(Activity::POST, Item::GRAVITY_PARENT, true);
		DBA::insert('post-content', ['uri-id' => $uriId, 'body' => 'My quote']);
		DBA::insert('post-quote', ['uri-id' => $uriId, 'quote-uri-id' => self::QUOTED_URI_ID]);
		DBA::delete('post-user', ['uri-id' => self::QUOTED_URI_ID]);

		self::assertSame([['post', DI::l10n()->t('%s created a new post', 'Self contact')]], $this->simplify($this->factory()->getHomeList()));
	}

	private function insertItem(string $verb, int $gravity, bool $wall): int
	{
		$uriId = ItemURI::insert(['uri' => 'https://friendica.local/objects/' . uniqid('notify', true)]);

		DBA::insert('post-user', [
			'uri-id'        => $uriId,
			'uid'           => self::UID,
			'contact-id'    => self::SELF_PUBLIC_CONTACT,
			'author-id'     => self::SELF_PUBLIC_CONTACT,
			'owner-id'      => self::SELF_PUBLIC_CONTACT,
			'parent-uri-id' => self::THREAD_URI_ID,
			'thr-parent-id' => self::THREAD_URI_ID,
			'gravity'       => $gravity,
			'network'       => Protocol::DFRN,
			'vid'           => Verb::getID($verb),
			'unseen'        => true,
			'visible'       => true,
			'origin'        => true,
			'wall'          => $wall,
		]);

		return $uriId;
	}

	private function factory(): FormattedNotify
	{
		$session = $this->createStub(IHandleUserSessions::class);
		$session->method('getLocalUserId')->willReturn(self::UID);
		$session->method('getPublicContactId')->willReturn(self::SELF_PUBLIC_CONTACT);

		return new FormattedNotify(new NullLogger(), DI::notify(), DI::baseUrl(), DI::l10n(), $session);
	}

	/**
	 * @return array{0: string, 1: string}[] Label and text of every notification
	 */
	private function simplify(BaseCollection $notifies): array
	{
		return array_map(static function ($notify): array {
			$data = $notify->toArray();

			return [$data['label'], $data['text']];
		}, $notifies->getArrayCopy());
	}
}
