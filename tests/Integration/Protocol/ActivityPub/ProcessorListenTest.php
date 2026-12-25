<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol\ActivityPub;

use Friendica\Base\Cache\Enum\Duration;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\ItemURI;
use Friendica\Delivery\Protocol\ActivityPub\Processor;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Strings;

class ProcessorListenTest extends FixtureTestCase
{
	private function createContact(string $host = 'pleroma.example', bool $blocked = false): string
	{
		$url = 'https://' . $host . '/users/' . uniqid();
		DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => Strings::normaliseLink($url), 'uri-id' => ItemURI::getIdByURI($url), 'network' => 'apub', 'blocked' => $blocked]);
		return $url;
	}

	/**
	 * Activity array like the receiver creates it out of a listen activity of Pleroma
	 */
	private function listen(string $actor, array $listen = []): array
	{
		return [
			'id'          => 'https://pleroma.example/activities/' . uniqid(),
			'object_id'   => 'https://pleroma.example/objects/' . uniqid(),
			'object_type' => 'as:Audio',
			'published'   => '2026-12-05T10:06:17.247158Z',
			'actor'       => $actor,
			'receiver'    => [0 => 0],
			'listen'      => array_merge([
				'artist' => 'Rose Gray',
				'title'  => 'Blink Twice',
				'album'  => 'Blink Twice',
				'length' => 200248,
			], $listen),
		];
	}

	/**
	 * Activity array like the receiver creates it out of a listen activity of Funkwhale
	 *
	 * The track is prepared in the cache, so that it is "fetched" without a request.
	 *
	 * @see outbox_create_listening() in funkwhale_api/federation/routes.py
	 */
	private function funkwhaleListen(string $actor, array $track): array
	{
		$this->cacheTrack($track);

		$id = 'https://funkwhale.example/federation/music/listenings/' . uniqid();

		return [
			'id'          => $id,
			'object_id'   => $track['id'],
			'object_type' => 'fw:Track',
			'actor'       => $actor,
			'receiver'    => [0 => 0],
			'listen'      => ['artist' => null, 'title' => null, 'album' => null, 'length' => null],
			'raw'         => json_encode([
				'type'     => 'Listen',
				'id'       => $id,
				'object'   => ['type' => 'Track', 'id' => $track['id']],
				'audience' => 'everyone',
				'@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', 'https://funkwhale.audio/ns', ['manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers', 'Hashtag' => 'as:Hashtag']],
				'to'       => ['https://www.w3.org/ns/activitystreams#Public'],
				'actor'    => $actor,
			]),
		];
	}

	private function cacheTrack(array $track): void
	{
		DI::cache()->set(Processor::CACHEKEY_FETCH_ACTIVITY . '0:' . hash('sha256', $track['id']), $track, Duration::FIVE_MINUTES);
	}

	/**
	 * @see TrackSerializer::to_representation() in funkwhale_api/federation/serializers.py
	 */
	private function funkwhaleTrack(array $fields = []): array
	{
		return array_merge([
			'type'          => 'Track',
			'id'            => 'https://funkwhale.example/federation/music/tracks/' . uniqid(),
			'name'          => 'Blink Twice',
			'published'     => '2026-12-01T09:00:00+00:00',
			'musicbrainzId' => '0F9FA2D8-1C5F-4A3E-9D55-6A1B9C3F6D2E',
			'position'      => 3,
			'disc'          => 1,
			'artist_credit' => [['type' => 'ArtistCredit', 'artist' => ['type' => 'Artist', 'name' => 'Rose Gray'], 'joinphrase' => '', 'credit' => 'Rose Gray', 'index' => 0]],
			'album'         => ['type' => 'Album', 'id' => 'https://funkwhale.example/federation/music/albums/' . uniqid(), 'name' => 'Louder, Please'],
			'@context'      => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1', 'https://funkwhale.audio/ns'],
		], $fields);
	}

	private function getListen(string $uri): array
	{
		$uriId = ItemURI::getIdByURI($uri, false);
		if (empty($uriId)) {
			return [];
		}

		$listen = DBA::selectFirst('listen', ['author-id', 'track-id', 'created'], ['uri-id' => $uriId]);
		if (empty($listen)) {
			return [];
		}

		return array_merge($listen, DBA::selectFirst('listen-track', ['artist', 'title', 'album', 'length', 'musicbrainz-id'], ['id' => $listen['track-id']]));
	}

	public function testListenIsStored(): void
	{
		$actor    = $this->createContact();
		$activity = $this->listen($actor);

		Processor::processListen($activity);

		$listen = $this->getListen($activity['id']);
		self::assertSame(Contact::getIdForURL($actor), (int) $listen['author-id']);
		self::assertSame('2026-12-05 10:06:17', $listen['created']);
		self::assertSame('Rose Gray', $listen['artist']);
		self::assertSame('Blink Twice', $listen['title']);
		self::assertSame('Blink Twice', $listen['album']);
		self::assertSame(200248, (int) $listen['length']);
	}

	public function testListenWithoutAlbumAndLengthIsStored(): void
	{
		$activity = $this->listen($this->createContact(), ['album' => null, 'length' => null]);

		Processor::processListen($activity);

		$listen = $this->getListen($activity['id']);
		self::assertSame('Blink Twice', $listen['title']);
		self::assertNull($listen['album']);
		self::assertNull($listen['length']);
	}

	public function testNegativeLengthIsIgnored(): void
	{
		$activity = $this->listen($this->createContact(), ['length' => -1]);

		Processor::processListen($activity);

		self::assertNull($this->getListen($activity['id'])['length']);
	}

	public function testLongValuesAreTruncated(): void
	{
		$activity = $this->listen($this->createContact(), ['title' => '  ' . str_repeat('ä', 300) . '  ']);

		Processor::processListen($activity);

		self::assertSame(str_repeat('ä', 255), $this->getListen($activity['id'])['title']);
	}

	public static function dataUnsupportedListen(): array
	{
		return [
			'missing title'  => [['title' => null]],
			'missing artist' => [['artist' => null]],
			'empty title'    => [['title' => '   ']],
			'array artist'   => [['artist' => ['Rose Gray']]],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('dataUnsupportedListen')]
	public function testUnsupportedListenIsIgnored(array $listen): void
	{
		$activity = $this->listen($this->createContact(), $listen);

		Processor::processListen($activity);

		self::assertSame([], $this->getListen($activity['id']));
	}

	public function testListenWithoutTrackDataIsIgnored(): void
	{
		// e.g. when the object isn't embedded
		$activity = $this->listen($this->createContact());
		unset($activity['listen']);

		Processor::processListen($activity);

		self::assertSame([], $this->getListen($activity['id']));
	}

	public function testNonPublicListenIsIgnored(): void
	{
		$activity = $this->listen($this->createContact());

		$activity['receiver'] = [42 => 42];

		Processor::processListen($activity);

		self::assertSame([], $this->getListen($activity['id']));
	}

	public function testListenFromTheFutureIsStoredWithCurrentDate(): void
	{
		$activity = $this->listen($this->createContact());

		$activity['published'] = '2099-01-01T00:00:00Z';

		Processor::processListen($activity);

		self::assertLessThanOrEqual(DateTimeFormat::utcNow(), $this->getListen($activity['id'])['created']);
	}

	public function testDuplicateListenIsStoredOnce(): void
	{
		$activity = $this->listen($this->createContact());

		Processor::processListen($activity);
		Processor::processListen($activity);

		self::assertSame(1, DBA::count('listen', ['uri-id' => ItemURI::getIdByURI($activity['id'], false)]));
	}

	public function testFunkwhaleListenIsStored(): void
	{
		$actor    = $this->createContact('funkwhale.example');
		$activity = $this->funkwhaleListen($actor, $this->funkwhaleTrack());

		Processor::processListen($activity);

		$listen = $this->getListen($activity['id']);
		self::assertSame(Contact::getIdForURL($actor), (int) $listen['author-id']);
		self::assertSame('Rose Gray', $listen['artist']);
		self::assertSame('Blink Twice', $listen['title']);
		self::assertSame('Louder, Please', $listen['album']);
		self::assertNull($listen['length']);
		self::assertSame('0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e', $listen['musicbrainz-id']);
	}

	public function testFunkwhaleArtistCreditsAreOrderedByIndex(): void
	{
		$activity = $this->funkwhaleListen($this->createContact('funkwhale.example'), $this->funkwhaleTrack(['artist_credit' => [
			['type' => 'ArtistCredit', 'artist' => ['type' => 'Artist', 'name' => 'Jamie T'], 'joinphrase' => '', 'credit' => 'Jamie T', 'index' => 1],
			['type' => 'ArtistCredit', 'artist' => ['type' => 'Artist', 'name' => 'Rose Gray'], 'joinphrase' => ' feat. ', 'credit' => 'Rose Gray', 'index' => 0],
		]]));

		Processor::processListen($activity);

		self::assertSame('Rose Gray feat. Jamie T', $this->getListen($activity['id'])['artist']);
	}

	public function testFunkwhaleListenWithArtistListIsStored(): void
	{
		// Funkwhale before 1.4
		$track = $this->funkwhaleTrack(['artists' => [['type' => 'Artist', 'name' => 'Rose Gray'], ['type' => 'Artist', 'name' => 'Jamie T']]]);
		unset($track['artist_credit']);
		$activity = $this->funkwhaleListen($this->createContact('funkwhale.example'), $track);

		Processor::processListen($activity);

		self::assertSame('Rose Gray, Jamie T', $this->getListen($activity['id'])['artist']);
	}

	public function testInvalidMusicBrainzIdIsIgnored(): void
	{
		$activity = $this->funkwhaleListen($this->createContact('funkwhale.example'), $this->funkwhaleTrack(['musicbrainzId' => 'not-an-id']));

		Processor::processListen($activity);

		self::assertNull($this->getListen($activity['id'])['musicbrainz-id']);
	}

	public function testFunkwhaleListenWithUnusableTrackIsIgnored(): void
	{
		$activity = $this->funkwhaleListen($this->createContact('funkwhale.example'), $this->funkwhaleTrack(['artist_credit' => []]));

		Processor::processListen($activity);

		self::assertSame([], $this->getListen($activity['id']));
	}

	public function testListenWithOtherObjectTypeIsIgnored(): void
	{
		$activity = $this->funkwhaleListen($this->createContact('funkwhale.example'), $this->funkwhaleTrack());

		$activity['object_type'] = 'as:Audio';

		Processor::processListen($activity);

		self::assertSame([], $this->getListen($activity['id']));
	}

	public function testFunkwhaleTrackIsTakenFromTheTrustedActivity(): void
	{
		$activity = $this->funkwhaleListen($this->createContact('funkwhale.example'), $this->funkwhaleTrack());
		$forged   = $this->funkwhaleTrack(['name' => 'Forged']);
		$raw      = json_decode($activity['raw'], true);

		$this->cacheTrack($forged);
		$raw['object']['id'] = $forged['id'];
		$activity['raw']     = json_encode($raw);

		Processor::processListen($activity);

		self::assertSame('Blink Twice', $this->getListen($activity['id'])['title']);
	}

	public function testListenWithIdOfAnotherHostIsIgnored(): void
	{
		$activity = $this->listen($this->createContact());

		$activity['id'] = 'https://funkwhale.example/federation/music/listenings/' . uniqid();

		Processor::processListen($activity);

		self::assertSame([], $this->getListen($activity['id']));
	}

	public function testListenOfBlockedContactIsIgnored(): void
	{
		$activity = $this->listen($this->createContact('pleroma.example', true));

		Processor::processListen($activity);

		self::assertSame([], $this->getListen($activity['id']));
	}

	public function testLengthIsLimitedToTheColumnRange(): void
	{
		$activity = $this->listen($this->createContact(), ['length' => 99999999999]);

		Processor::processListen($activity);

		self::assertSame(4294967295, (int) $this->getListen($activity['id'])['length']);
	}
}
