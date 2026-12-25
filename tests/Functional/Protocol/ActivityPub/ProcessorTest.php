<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Protocol\ActivityPub;

use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\ItemURI;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Delivery\Protocol\ActivityPub\Receiver;
use Friendica\Delivery\Protocol\Relay;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use PHPUnit\Framework\Attributes\DataProvider;
use Friendica\Feature\Reaction\Collection;

class ProcessorTest extends FixtureTestCase
{
	private const URI = 'https://remote.example/objects/1';

	private const GUID = 'unsolicited-test-guid';

	// Public contact without followers in the fixture
	private const AUTHOR_ID = 43;

	public function testUnsolicitedMessageKeepsItemUriInUseByParallelInsert(): void
	{
		DI::config()->set('system', 'relay_scope', Relay::SCOPE_NONE);

		// A parallel Item::insert has already created the item-uri and stored media for it
		$uriId = ItemURI::insert(['uri' => self::URI, 'guid' => self::GUID]);
		DBA::insert('post-media', ['uri-id' => $uriId, 'url' => 'https://remote.example/a.png', 'type' => PostMedia::TYPE_IMAGE]);

		Processor::postItem(
			['receiver' => [0 => 0], 'completion-mode' => Receiver::COMPLETION_NONE],
			[
				'uri-id'          => $uriId,
				'uri'             => self::URI,
				'guid'            => self::GUID,
				'private'         => Item::PUBLIC,
				'gravity'         => Item::GRAVITY_PARENT,
				'author-id'       => self::AUTHOR_ID,
				'title'           => '',
				'body'            => 'unsolicited',
				'content-warning' => '',
			],
		);

		self::assertTrue(ItemURI::exists($uriId));
		self::assertTrue(DBA::exists('post-media', ['uri-id' => $uriId]));
	}

	public function testLocalPostIsNotUpdatedFromOutside(): void
	{
		$condition = ['uri-id' => 20001];
		$fields    = ['title', 'body'];
		$before    = DBA::selectFirst('post-content', $fields, $condition);

		// The author matches, so only the check for local posts rejects this update
		Processor::updateItem([
			'id'                    => 'https://friendica.local/objects/1',
			'author'                => 'https://friendica.local/profile/othercontact',
			'actor'                 => 'https://friendica.local/profile/othercontact',
			'object_type'           => 'as:Note',
			'updated'               => '2026-11-27T12:00:00Z',
			'name'                  => '',
			'content'               => 'defaced',
			'source'                => null,
			'tags'                  => [],
			'attachments'           => [],
			'emojis'                => [],
			'languages'             => [],
			'transmitted-languages' => [],
			'location'              => null,
			'generator'             => null,
		]);

		self::assertSame($before, DBA::selectFirst('post-content', $fields, $condition));
	}

	public static function dataTagger(): array
	{
		return [
			'contact'          => ['https://friendica.local/profile/friendcontact', false, true],
			'pending-follower' => ['https://friendica.local/profile/othercontact', true, false],
		];
	}

	#[DataProvider('dataTagger')]
	public function testLocalPostIsOnlyTaggedByContacts(string $actor, bool $pending, bool $expected): void
	{
		if ($pending) {
			// Anybody can create a pending follower by sending a "Follow"
			DBA::insert('contact', [
				'uid'     => 1042,
				'uri-id'  => 20043,
				'url'     => $actor,
				'nurl'    => 'http://friendica.local/profile/othercontact',
				'name'    => 'othercontact',
				'nick'    => 'othercontact',
				'rel'     => Contact::FOLLOWER,
				'pending' => true,
				'network' => Protocol::ACTIVITYPUB,
			]);
		}

		Processor::addTag([
			'object_content' => 'injected',
			'object_id'      => 'https://friendica.local/search?tag=injected',
			'target_id'      => 'https://friendica.local/objects/1',
			'actor'          => $actor,
			'receiver'       => [1042 => 1042],
		]);

		self::assertSame($expected, DBA::exists('tag-view', ['uri-id' => 20001, 'name' => 'injected']));
	}

	public static function dataFeaturing(): array
	{
		return [
			'author'                => ['https://friendica.local/profile/othercontact', false, true],
			'same-system-as-person' => ['https://friendica.local/profile/selfcontact', false, false],
			'same-system-as-group'  => ['https://friendica.local/profile/selfcontact', true, true],
		];
	}

	#[DataProvider('dataFeaturing')]
	public function testOnlyAuthorOrGroupSystemFeaturesAPost(string $actor, bool $ownerIsGroup, bool $expected): void
	{
		DBA::update('apcontact', ['featured' => 'https://friendica.local/featured/selfcontact', 'updated' => DateTimeFormat::utcNow()], ['url' => 'https://friendica.local/profile/selfcontact']);
		DBA::insert('apcontact', [
			'url'      => 'https://friendica.local/profile/othercontact',
			'uri-id'   => 20043,
			'type'     => 'Person',
			'nick'     => 'othercontact',
			'inbox'    => 'https://friendica.local/inbox/othercontact',
			'featured' => 'https://friendica.local/featured/othercontact',
			'pubkey'   => 'key',
			'updated'  => DateTimeFormat::utcNow(),
		]);

		// Every copy of this post is authored and owned by othercontact
		if ($ownerIsGroup) {
			DBA::update('contact', ['contact-type' => Contact::TYPE_COMMUNITY], ['id' => 3043]);
		}

		Processor::addToFeaturedCollection(['actor' => $actor, 'object_id' => 'https://friendica.local/objects/3']);

		self::assertSame($expected, DBA::exists('post-collection', ['uri-id' => 20003, 'type' => Collection::FEATURED]));
	}

	public static function dataUndo(): array
	{
		return [
			'actor-of-the-activity' => ['https://friendica.local/profile/selfcontact', true],
			'somebody-else'         => ['https://friendica.local/profile/othercontact', false],
		];
	}

	#[DataProvider('dataUndo')]
	public function testOnlyTheActorUndoesAnActivity(string $actor, bool $expected): void
	{
		$uri  = 'https://friendica.local/activities/like/1';
		$post = [
			'uri-id'        => ItemURI::insert(['uri' => $uri, 'guid' => 'undo-test-guid']),
			'parent-uri-id' => 20001,
			'thr-parent-id' => 20001,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'network'       => Protocol::ACTIVITYPUB,
			'owner-id'      => 3048, // selfcontact (public)
			'author-id'     => 3048, // selfcontact (public)
			'causer-id'     => 3048, // selfcontact (public)
			'vid'           => 401,  // like
			'private'       => Item::PUBLIC,
			'visible'       => 1,
			'deleted'       => 0,
		];
		DBA::insert('post', $post);
		DBA::insert('post-user', $post + ['uid' => 0, 'contact-id' => 3048]);

		Processor::undoActivity([
			'object_id'    => $uri,
			'object_actor' => 'https://friendica.local/profile/selfcontact',
			'actor'        => $actor,
		]);

		self::assertSame($expected, DBA::exists('post-user', ['uri-id' => $post['uri-id'], 'deleted' => true]));
	}
}
