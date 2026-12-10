<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Listen\Repository;

use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Feature\Listen\Repository\Listen;
use Friendica\Feature\Listen\TrackMetadata;
use Friendica\Test\FixtureTestCase;
use Friendica\Base\Util\Clock\FrozenClock;

final class ListenTest extends FixtureTestCase
{
	private Listen $listens;

	protected function setUp(): void
	{
		parent::setUp();

		$this->listens = new Listen($this->dice->create(Database::class), $this->dice->create(DbaDefinition::class), new FrozenClock(new \DateTimeImmutable('2026-12-05 11:00:00', new \DateTimeZone('UTC'))));
	}

	private function createUriId(): int
	{
		DBA::insert('item-uri', ['uri' => 'https://pleroma.example/activities/' . uniqid()]);
		return DBA::lastInsertId();
	}

	private function createPublicContact(): int
	{
		$url = 'https://pleroma.example/users/' . uniqid();
		DBA::insert('contact', ['uid' => 0, 'url' => $url, 'nurl' => $url]);
		return DBA::lastInsertId();
	}

	public function testInsertStoresListenAndTrack(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();

		self::assertTrue($this->listens->insert($uriId, $authorId, new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248), '2026-12-05 10:06:17'));

		$listen = DBA::selectFirst('listen', ['author-id', 'track-id', 'created'], ['uri-id' => $uriId]);
		self::assertSame($authorId, (int) $listen['author-id']);
		self::assertSame('2026-12-05 10:06:17', $listen['created']);

		$track = DBA::selectFirst('listen-track', ['artist', 'title', 'album', 'length'], ['id' => $listen['track-id']]);
		self::assertSame(['artist' => 'Rose Gray', 'title' => 'Blink Twice', 'album' => 'Blink Twice', 'length' => 200248], [
			'artist' => $track['artist'],
			'title'  => $track['title'],
			'album'  => $track['album'],
			'length' => (int) $track['length'],
		]);
	}

	public function testInsertStoresTrackWithoutAlbumAndLength(): void
	{
		$uriId = $this->createUriId();

		self::assertTrue($this->listens->insert($uriId, $this->createPublicContact(), new TrackMetadata('Rose Gray', 'Blink Twice'), '2026-12-05 10:06:17'));

		$listen = DBA::selectFirst('listen', ['track-id'], ['uri-id' => $uriId]);
		$track  = DBA::selectFirst('listen-track', ['album', 'length'], ['id' => $listen['track-id']]);
		self::assertNull($track['album']);
		self::assertNull($track['length']);
	}

	public function testInsertIgnoresDuplicateActivity(): void
	{
		$uriId    = $this->createUriId();
		$authorId = $this->createPublicContact();
		$track    = new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice');

		self::assertTrue($this->listens->insert($uriId, $authorId, $track, '2026-12-05 10:06:17'));
		self::assertFalse($this->listens->insert($uriId, $authorId, $track, '2026-12-05 10:06:17'));
		self::assertSame(1, DBA::count('listen', ['uri-id' => $uriId]));
	}

	public function testListensOfTheSameTrackShareOneTrack(): void
	{
		$first  = $this->createUriId();
		$second = $this->createUriId();

		self::assertTrue($this->listens->insert($first, $this->createPublicContact(), new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248), '2026-12-05 10:06:17'));
		self::assertTrue($this->listens->insert($second, $this->createPublicContact(), new TrackMetadata('ROSE GRAY ', 'blink twice', 'Blink Twice', 201000), '2026-12-05 10:10:00'));

		$firstTrack  = DBA::selectFirst('listen', ['track-id'], ['uri-id' => $first])['track-id'];
		$secondTrack = DBA::selectFirst('listen', ['track-id'], ['uri-id' => $second])['track-id'];
		self::assertSame($firstTrack, $secondTrack);

		// The first received spelling and length are kept
		$track = DBA::selectFirst('listen-track', ['artist', 'length'], ['id' => $firstTrack]);
		self::assertSame('Rose Gray', $track['artist']);
		self::assertSame(200248, (int) $track['length']);
	}

	public function testHasListens(): void
	{
		$listener = $this->createPublicContact();
		$other    = $this->createPublicContact();

		self::assertFalse($this->listens->hasListens($listener));

		$this->listens->insert($this->createUriId(), $listener, new TrackMetadata('Rose Gray', 'Blink Twice'), '2026-12-05 10:06:17');

		self::assertTrue($this->listens->hasListens($listener));
		self::assertFalse($this->listens->hasListens($other));
	}

	public function testGetRecentReturnsNewestFirstWithPaging(): void
	{
		$listener = $this->createPublicContact();
		$this->listens->insert($this->createUriId(), $listener, new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248), '2026-12-05 10:06:17');
		$this->listens->insert($this->createUriId(), $listener, new TrackMetadata('SOAK', 'subaru', 'decembers', 211301), '2026-12-05 10:54:15');
		$this->listens->insert($this->createUriId(), $listener, new TrackMetadata('Jamie T', 'Waist 36 Leg 32'), '2026-12-05 10:57:56');
		$this->listens->insert($this->createUriId(), $this->createPublicContact(), new TrackMetadata('Other', 'Listener'), '2026-12-05 11:00:00');

		self::assertSame([
			['artist' => 'Jamie T', 'title' => 'Waist 36 Leg 32', 'album' => null, 'length' => null, 'created' => '2026-12-05 10:57:56'],
			['artist' => 'SOAK', 'title' => 'subaru', 'album' => 'decembers', 'length' => 211301, 'created' => '2026-12-05 10:54:15'],
		], $this->listens->getRecent($listener, 0, 2));

		self::assertSame(['Blink Twice'], array_column($this->listens->getRecent($listener, 2, 2), 'title'));
	}

	public function testListensOfOtherTracksHaveOtherTracks(): void
	{
		$first  = $this->createUriId();
		$second = $this->createUriId();
		$author = $this->createPublicContact();

		self::assertTrue($this->listens->insert($first, $author, new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice'), '2026-12-05 10:06:17'));
		self::assertTrue($this->listens->insert($second, $author, new TrackMetadata('Rose Gray', 'Wet & Wild', 'Louder, Please'), '2026-12-05 10:10:00'));

		self::assertNotSame(
			DBA::selectFirst('listen', ['track-id'], ['uri-id' => $first])['track-id'],
			DBA::selectFirst('listen', ['track-id'], ['uri-id' => $second])['track-id'],
		);
	}

	public function testMusicBrainzIdIsStored(): void
	{
		$uriId = $this->createUriId();

		$this->listens->insert($uriId, $this->createPublicContact(), new TrackMetadata('Rose Gray', 'Blink Twice', 'Louder, Please', null, '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e'), '2026-12-05 10:06:17');

		$listen = DBA::selectFirst('listen', ['track-id'], ['uri-id' => $uriId]);
		self::assertSame('0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e', DBA::selectFirst('listen-track', ['musicbrainz-id'], ['id' => $listen['track-id']])['musicbrainz-id']);
	}

	public function testMusicBrainzIdIsAddedToExistingTrack(): void
	{
		$first  = $this->createUriId();
		$second = $this->createUriId();
		$author = $this->createPublicContact();

		$this->listens->insert($first, $author, new TrackMetadata('Rose Gray', 'Blink Twice', 'Louder, Please', 200248), '2026-12-05 10:06:17');
		$this->listens->insert($second, $author, new TrackMetadata('Rose Gray', 'Blink Twice', 'Louder, Please', null, '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e'), '2026-12-05 10:10:00');

		$trackId = DBA::selectFirst('listen', ['track-id'], ['uri-id' => $first])['track-id'];
		$track   = DBA::selectFirst('listen-track', ['length', 'musicbrainz-id'], ['id' => $trackId]);
		self::assertSame(200248, (int) $track['length']);
		self::assertSame('0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e', $track['musicbrainz-id']);
	}

	public function testExistingMusicBrainzIdIsKept(): void
	{
		$first  = $this->createUriId();
		$author = $this->createPublicContact();

		$this->listens->insert($first, $author, new TrackMetadata('Rose Gray', 'Blink Twice', null, null, '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e'), '2026-12-05 10:06:17');
		$this->listens->insert($this->createUriId(), $author, new TrackMetadata('Rose Gray', 'Blink Twice', null, null, '11111111-2222-3333-4444-555555555555'), '2026-12-05 10:10:00');

		$trackId = DBA::selectFirst('listen', ['track-id'], ['uri-id' => $first])['track-id'];
		self::assertSame('0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e', DBA::selectFirst('listen-track', ['musicbrainz-id'], ['id' => $trackId])['musicbrainz-id']);
	}

	public function testInsertUsesTheClockForTheReceivedDates(): void
	{
		$uriId = $this->createUriId();

		$this->listens->insert($uriId, $this->createPublicContact(), new TrackMetadata('Rose Gray', 'Blink Twice'), '2026-12-05 10:06:17');

		$listen = DBA::selectFirst('listen', ['track-id', 'received'], ['uri-id' => $uriId]);
		self::assertSame('2026-12-05 11:00:00', $listen['received']);
		self::assertSame('2026-12-05 11:00:00', DBA::selectFirst('listen-track', ['created'], ['id' => $listen['track-id']])['created']);
	}

	public function testInsertTruncatesTheTrack(): void
	{
		$uriId = $this->createUriId();

		$this->listens->insert($uriId, $this->createPublicContact(), new TrackMetadata(str_repeat('ä', 300), 'Blink Twice', null, 99999999999), '2026-12-05 10:06:17');

		$listen = DBA::selectFirst('listen', ['track-id'], ['uri-id' => $uriId]);
		$track  = DBA::selectFirst('listen-track', ['artist', 'length'], ['id' => $listen['track-id']]);
		self::assertSame(str_repeat('ä', 255), $track['artist']);
		self::assertSame(4294967295, (int) $track['length']);
	}
}
