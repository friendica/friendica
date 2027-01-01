<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\src\Protocol\ActivityPub;

use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Protocol\ActivityPub\Receiver;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\JsonLD;
use PHPUnit\Framework\Attributes\DataProvider;

class ReceiverTest extends FixtureTestCase
{
	private const OBJECT_ID = 'https://video.example/videos/1';

	/**
	 * Builds a compacted object with a single "as:url" entry.
	 *
	 * @param array|string $url
	 */
	private static function compactedObject(string $type, $url): array
	{
		return ['@id' => self::OBJECT_ID, '@type' => $type, 'as:url' => $url];
	}

	private static function htmlLink(string $href): array
	{
		return [['@type' => 'as:Link', 'as:href' => ['@id' => $href], 'as:mediaType' => 'text/html']];
	}

	/**
	 * Seeds the parse_url cache, so the audio/video branch doesn't fetch the URL.
	 */
	private function seedSiteinfoCache(string $url): void
	{
		DBA::insert('parsed_url', [
			'url_hash' => hash('sha256', $url),
			'oembed'   => false,
			'url'      => $url,
			'content'  => serialize(['url' => $url, 'type' => 'link']),
			'created'  => DateTimeFormat::utcNow(),
			'expires'  => DateTimeFormat::utc('now + 1 day'),
		]);
	}

	public static function dataInvalidAlternateUrl(): array
	{
		return [
			'video-link-javascript' => [self::compactedObject('as:Video', self::htmlLink('javascript:alert(document.domain)'))],
			'audio-link-javascript' => [self::compactedObject('as:Audio', self::htmlLink('javascript:alert(document.domain)'))],
			'video-link-data'       => [self::compactedObject('as:Video', self::htmlLink('data:text/html,<script>alert(1)</script>'))],
			'video-plain-url'       => [self::compactedObject('as:Video', ['@id' => 'javascript:alert(document.domain)'])],
			'note-plain-url'        => [self::compactedObject('as:Note', ['@id' => 'javascript:alert(document.domain)'])],
		];
	}

	#[DataProvider('dataInvalidAlternateUrl')]
	public function testInvalidAlternateUrlIsDropped(array $object): void
	{
		$objectData = Receiver::getObjectDataFromActivity($object);

		self::assertNull($objectData['alternate-url']);
	}

	public static function dataValidAlternateUrl(): array
	{
		return [
			'video-link' => ['as:Video', 'https://video.example/w/abc'],
			'audio-link' => ['as:Audio', 'https://audio.example/track/abc'],
		];
	}

	#[DataProvider('dataValidAlternateUrl')]
	public function testValidAlternateUrlIsKept(string $type, string $href): void
	{
		$this->seedSiteinfoCache($href);

		$objectData = Receiver::getObjectDataFromActivity(self::compactedObject($type, self::htmlLink($href)));

		self::assertSame($href, $objectData['alternate-url']);
	}

	private static function cacheFetchedActivity(string $url, array $data): void
	{
		DI::cache()->set(Processor::CACHEKEY_FETCH_ACTIVITY . '0:' . hash('sha256', $url), ['@context' => 'https://www.w3.org/ns/activitystreams'] + $data);
	}

	public static function dataInlineObjectOfFetchedActivity(): array
	{
		$local  = 'https://friendica.local/objects/100';
		$remote = 'https://domain.tld/objects/1';
		$alice  = 'https://friendica.local/profile/selfcontact';
		$bob    = 'https://domain.tld/profile/remotecontact';

		return [
			'own-object'     => [['id' => $local, 'type' => 'Event', 'attributedTo' => $alice, 'content' => 'inline'], $alice, 'inline'],
			'reference-only' => [$local, $alice, 'origin'],
			'foreign-object' => [['id' => $remote, 'type' => 'Event', 'attributedTo' => $alice, 'content' => 'inline'], $bob, 'origin'],
			'foreign-author' => [['id' => $local, 'type' => 'Event', 'attributedTo' => $bob, 'content' => 'inline'], $alice, 'origin'],
		];
	}

	#[DataProvider('dataInlineObjectOfFetchedActivity')]
	public function testInlineObjectOfFetchedActivityHasToBelongToItsSystem(array|string $object, string $origin_author, string $expected): void
	{
		$activityId = 'https://friendica.local/activities/1';
		$actor      = 'https://friendica.local/profile/selfcontact';
		$objectId   = is_array($object) ? $object['id'] : $object;

		self::cacheFetchedActivity($activityId, ['id' => $activityId, 'type' => 'Invite', 'actor' => $actor, 'object' => $object]);
		self::cacheFetchedActivity($objectId, ['id' => $objectId, 'type' => 'Event', 'attributedTo' => $origin_author, 'content' => 'origin']);

		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => $activityId,
			'type'     => 'Invite',
			'actor'    => $actor,
			'object'   => $objectId,
		]);

		$trustSource = false;
		$objectData  = Receiver::prepareObjectData($activity, 0, true, $trustSource);

		self::assertTrue($trustSource);
		self::assertSame($expected, $objectData['content']);
	}

	public static function dataAnnouncedActivity(): array
	{
		return [
			'actor-of-the-group-system' => ['https://domain.tld/profile/remotecontact', true],
			'actor-of-another-system'   => ['https://friendica.local/profile/selfcontact', false],
		];
	}

	#[DataProvider('dataAnnouncedActivity')]
	public function testGroupSignatureOnlyConfirmsActorsOfItsSystem(string $actor, bool $expected): void
	{
		$group  = 'https://domain.tld/profile/remotecontact';
		$likeId = 'https://' . parse_url($actor, PHP_URL_HOST) . '/activities/like/1';

		DBA::insert('apcontact', [
			'url'     => $group,
			'uri-id'  => 20049,
			'type'    => 'Group',
			'nick'    => 'remotecontact',
			'inbox'   => 'https://domain.tld/inbox/remotecontact',
			'pubkey'  => 'key',
			'updated' => DateTimeFormat::utcNow(),
		]);

		DI::config()->set('system', 'decoupled_receiver', true);
		DI::config()->set('debug', 'ap_inbox_store_untrusted', true);

		// The origin doesn't confirm the activity
		DI::cache()->set(Processor::CACHEKEY_FETCH_ACTIVITY . '0:' . hash('sha256', $likeId), []);

		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => 'https://domain.tld/activities/announce/1',
			'type'     => 'Announce',
			'actor'    => $group,
			'object'   => [
				'id'     => $likeId,
				'type'   => 'Like',
				'actor'  => $actor,
				'object' => 'https://friendica.local/objects/1',
			],
		]);

		Receiver::processActivity($activity, '', 0, true, true, [$group]);

		self::assertTrue(DBA::exists('inbox-entry', ['activity-id' => $likeId, 'trust' => $expected]));
	}

	public function testFetchedObjectDoesNotConfirmADeletion(): void
	{
		$objectId = 'https://friendica.local/objects/1';
		$actor    = 'https://friendica.local/profile/selfcontact';

		// The origin still serves the object that somebody else claims to delete
		DI::cache()->set(Processor::CACHEKEY_FETCH_ACTIVITY . '0:' . hash('sha256', $objectId), [
			'@context'     => 'https://www.w3.org/ns/activitystreams',
			'id'           => $objectId,
			'type'         => 'Note',
			'attributedTo' => $actor,
			'content'      => 'still here',
		]);

		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => $objectId,
			'type'     => 'Delete',
			'actor'    => $actor,
			'object'   => ['id' => $objectId, 'type' => 'Note'],
		]);

		$trustSource = false;
		Receiver::prepareObjectData($activity, 0, true, $trustSource);

		self::assertFalse($trustSource);
	}

	public static function dataDeletion(): array
	{
		$known   = 'https://friendica.local/objects/1';
		$unknown = 'https://friendica.local/objects/unknown';
		// This has to differ from the unknown post, since "arrived-activity" is a memory table that isn't rolled back
		$arrived = 'https://friendica.local/objects/arrived';

		$post  = ['activity-id' => $unknown . '#create', 'object-id' => $unknown, 'type' => 'as:Create', 'object-type' => 'as:Note'];
		$boost = ['activity-id' => $unknown, 'object-id' => $known, 'type' => 'as:Announce', 'object-type' => 'as:Note'];

		return [
			'known-post'       => [['id' => $known, 'type' => 'Tombstone'], [], true],
			'known-post-url'   => [$known, [], true],
			'queued-post'      => [['id' => $unknown, 'type' => 'Tombstone'], ['inbox-entry' => $post], true],
			'queued-boost'     => [['id' => $unknown, 'type' => 'Tombstone'], ['inbox-entry' => $boost], true],
			'arrived-post'     => [['id' => $arrived, 'type' => 'Tombstone'], ['arrived-activity' => ['object-id' => $arrived]], true],
			'unknown-post'     => [['id' => $unknown, 'type' => 'Tombstone'], [], false],
			'unknown-post-url' => [$unknown, [], false],
		];
	}

	#[DataProvider('dataDeletion')]
	public function testDeletionOfUnknownPostIsNotQueued(array|string $object, array $rows, bool $expected): void
	{
		$actor    = 'https://friendica.local/profile/selfcontact';
		$objectId = is_array($object) ? $object['id'] : $object;

		foreach ($rows as $table => $fields) {
			DBA::insert($table, $fields + ['received' => DateTimeFormat::utcNow()], Database::INSERT_IGNORE);
		}

		// The origin doesn't provide the object anymore
		DI::cache()->set(Processor::CACHEKEY_FETCH_ACTIVITY . '0:' . hash('sha256', $objectId), []);

		self::processDeletion($objectId . '#delete', $actor, $object);

		self::assertSame($expected, DBA::exists('inbox-entry', ['activity-id' => $objectId . '#delete']));
	}

	public function testDeletionOfAccountIsQueued(): void
	{
		$actor = 'https://friendica.local/profile/selfcontact';

		self::processDeletion($actor . '#delete', $actor, $actor);

		self::assertTrue(DBA::exists('inbox-entry', ['activity-id' => $actor . '#delete', 'object-type' => 'as:Person']));
	}

	private static function processDeletion(string $id, string $actor, array|string $object): void
	{
		DI::config()->set('system', 'decoupled_receiver', true);
		DI::config()->set('system', 'worker_dont_fork', true);

		$activity = JsonLD::compact([
			'@context' => 'https://www.w3.org/ns/activitystreams',
			'id'       => $id,
			'type'     => 'Delete',
			'actor'    => $actor,
			'object'   => $object,
		]);

		Receiver::processActivity($activity, '', 0, true, true, [$actor], $actor);
	}

	public function testPleromaListenIsPrepared(): void
	{
		$activity = JsonLD::compact(json_decode(file_get_contents(__DIR__ . '/../../../Fixtures/jsonld/input/pleroma-listen.json'), true));

		$trustSource = true;
		$objectData  = Receiver::prepareObjectData($activity, 0, true, $trustSource);

		self::assertSame('https://pleroma.example/activities/84bfd71d-f659-49a5-b777-02f0910dbc2e', $objectData['id']);
		self::assertSame('https://pleroma.example/objects/19128af5-26a7-43e6-9841-b025599a93db', $objectData['object_id']);
		self::assertSame('as:Audio', $objectData['object_type']);
		self::assertSame('2026-12-05T10:06:17.247158Z', $objectData['published']);
		self::assertSame(['artist' => 'Rose Gray', 'title' => 'Blink Twice', 'album' => 'Blink Twice', 'length' => 200248], $objectData['listen']);
		self::assertArrayHasKey(0, $objectData['receiver']);
	}

	public static function dataFederatedCategories(): array
	{
		$inline = ['skos' => 'http://www.w3.org/2004/02/skos/core#', 'Category' => 'skos:Concept'];
		$id     = 'https://blog.example/?term_id=19';

		return [
			'wordpress' => [
				['https://w3id.org/fep/2fa1', $inline],
				[
					['type' => 'Hashtag', 'href' => 'https://blog.example/tag/science/', 'name' => '#Science'],
					['type' => 'Category', 'id' => $id, 'name' => 'Realitätsabgleich', 'url' => 'https://blog.example/category/reality/'],
				],
				[['id' => $id, 'name' => 'Realitätsabgleich', 'relations' => []]],
			],
			'fep-context' => [
				['https://w3id.org/fep/2fa1'],
				[['type' => 'Category', 'id' => $id, 'name' => 'Science']],
				[['id' => $id, 'name' => 'Science', 'relations' => []]],
			],
			'multiple-types' => [
				['https://w3id.org/fep/2fa1'],
				[['type' => ['Collection', 'Category'], 'id' => $id, 'name' => 'Science']],
				[['id' => $id, 'name' => 'Science', 'relations' => []]],
			],
			'language-of-the-post' => [
				['https://w3id.org/fep/2fa1'],
				[['type' => 'Category', 'id' => $id, 'nameMap' => ['en' => 'Science', 'de' => 'Wissenschaft']]],
				[['id' => $id, 'name' => 'Wissenschaft', 'relations' => []]],
			],
			'relations' => [
				['https://w3id.org/fep/2fa1', $inline],
				[[
					'type'       => 'Category',
					'id'         => $id,
					'name'       => 'Science',
					'inScheme'   => 'https://w3id.org/fep/2fa1#Topic',
					'exactMatch' => ['https://www.wikidata.org/entity/Q336', 'https://other.example/science', 'https://other.example/science'],
					'closeMatch' => [],
					'broader'    => ['type' => 'Category', 'id' => 'https://blog.example/?term_id=1', 'name' => 'Knowledge'],
				]],
				[['id' => $id, 'name' => 'Science', 'relations' => [
					'inScheme'   => ['https://w3id.org/fep/2fa1#Topic'],
					'exactMatch' => ['https://www.wikidata.org/entity/Q336', 'https://other.example/science'],
					'closeMatch' => [],
					'broader'    => ['https://blog.example/?term_id=1'],
				]]],
			],
			'invalid-relations' => [
				['https://w3id.org/fep/2fa1'],
				[['type' => 'Category', 'id' => $id, 'name' => 'Science', 'broader' => [$id, 'javascript:alert(1)']]],
				[['id' => $id, 'name' => 'Science', 'relations' => ['broader' => []]]],
			],
			'invalid' => [
				['https://w3id.org/fep/2fa1'],
				[
					['type' => 'Category', 'id' => 'javascript:alert(1)', 'name' => 'Script'],
					['type' => 'Category', 'id' => 'https://blog.example/?term_id=20'],
					['type' => 'Category', 'name' => 'Without id'],
				],
				[],
			],
			'hashtag-only' => [
				[],
				[['type' => 'Hashtag', 'href' => 'https://blog.example/tag/science/', 'name' => '#Science']],
				[],
			],
		];
	}

	#[DataProvider('dataFederatedCategories')]
	public function testFederatedCategoriesArePrepared(array $context, array $tags, array $expected): void
	{
		$object = JsonLD::compact([
			'@context'   => array_merge(['https://www.w3.org/ns/activitystreams'], $context),
			'type'       => 'Note',
			'id'         => 'https://blog.example/?p=1',
			'contentMap' => ['de' => 'Hallo'],
			'tag'        => $tags,
		]);

		$method = new \ReflectionMethod(Receiver::class, 'processCategories');

		self::assertSame($expected, $method->invoke(null, JsonLD::fetchElementArray($object, 'as:tag'), Processor::getPostLanguages($object)));
	}

	public function testFunkwhaleListenIsPrepared(): void
	{
		$activity = JsonLD::compact([
			'@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', 'https://funkwhale.audio/ns'],
			'type'     => 'Listen',
			'id'       => 'https://funkwhale.example/federation/music/listenings/1',
			'actor'    => 'https://funkwhale.example/federation/actors/alice',
			'object'   => ['type' => 'Track', 'id' => 'https://funkwhale.example/federation/music/tracks/1'],
			'to'       => ['https://www.w3.org/ns/activitystreams#Public'],
		]);

		$trustSource = true;
		$objectData  = Receiver::prepareObjectData($activity, 0, true, $trustSource);

		self::assertSame('https://funkwhale.example/federation/music/tracks/1', $objectData['object_id']);
		self::assertSame('fw:Track', $objectData['object_type']);
		self::assertSame(['artist' => null, 'title' => null, 'album' => null, 'length' => null], $objectData['listen']);
	}
}
