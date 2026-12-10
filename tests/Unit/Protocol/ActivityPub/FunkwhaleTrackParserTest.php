<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Protocol\ActivityPub;

use Friendica\Delivery\Protocol\ActivityPub\FunkwhaleTrackParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FunkwhaleTrackParserTest extends TestCase
{
	/**
	 * @see TrackSerializer::to_representation() in funkwhale_api/federation/serializers.py
	 */
	private function track(array $fields = []): array
	{
		return array_merge([
			'type'          => 'Track',
			'id'            => 'https://funkwhale.example/federation/music/tracks/5355f8b7-bbcc-4285-9c13-d21748084cc1',
			'name'          => 'Blink Twice',
			'position'      => 3,
			'published'     => '2026-12-05T10:06:17.247158Z',
			'musicbrainzId' => '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e',
			'artist_credit' => [
				[
					'artist'     => ['type' => 'Artist', 'name' => 'Rose Gray', 'musicbrainzId' => null],
					'credit'     => 'Rose Gray',
					'joinphrase' => ' feat. ',
					'index'      => 0,
				],
				[
					'artist'     => ['type' => 'Artist', 'name' => 'Jamie T', 'musicbrainzId' => null],
					'credit'     => 'Jamie T',
					'joinphrase' => '',
					'index'      => 1,
				],
			],
			'album' => [
				'type'          => 'Album',
				'id'            => 'https://funkwhale.example/federation/music/albums/aebd2be4-49a1-4ef5-aadf-27bff1001d4d',
				'name'          => 'Louder, Please',
				'musicbrainzId' => null,
			],
		], $fields);
	}

	public function testTrackIsParsed(): void
	{
		self::assertSame([
			'artist'         => 'Rose Gray feat. Jamie T',
			'title'          => 'Blink Twice',
			'album'          => 'Louder, Please',
			'musicbrainz-id' => '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e',
		], (new FunkwhaleTrackParser())->parse($this->track()));
	}

	public function testArtistCreditsAreOrderedByIndex(): void
	{
		$track = $this->track();

		$track['artist_credit'] = array_reverse($track['artist_credit']);

		self::assertSame('Rose Gray feat. Jamie T', (new FunkwhaleTrackParser())->parse($track)['artist']);
	}

	public function testArtistNameIsUsedWithoutCredit(): void
	{
		$track = $this->track(['artist_credit' => [['artist' => ['name' => 'Rose Gray'], 'credit' => '', 'joinphrase' => '']]]);

		self::assertSame('Rose Gray', (new FunkwhaleTrackParser())->parse($track)['artist']);
	}

	public function testArtistsOfOlderVersionsAreParsed(): void
	{
		$track = $this->track(['artists' => [['type' => 'Artist', 'name' => 'Rose Gray'], ['type' => 'Artist', 'name' => 'Jamie T']]]);
		unset($track['artist_credit']);

		self::assertSame('Rose Gray, Jamie T', (new FunkwhaleTrackParser())->parse($track)['artist']);
	}

	public function testReferencedAlbumAndMissingMusicBrainzIdAreNull(): void
	{
		$track = $this->track(['album' => 'https://funkwhale.example/federation/music/albums/aebd2be4-49a1-4ef5-aadf-27bff1001d4d', 'musicbrainzId' => null]);

		$listen = (new FunkwhaleTrackParser())->parse($track);
		self::assertNull($listen['album']);
		self::assertNull($listen['musicbrainz-id']);
	}

	public static function dataUnusableTrack(): array
	{
		return [
			'reference only' => [['type' => 'Track', 'id' => 'https://funkwhale.example/federation/music/tracks/1']],
			'other type'     => [['type' => 'Audio']],
			'no title'       => [['name' => ' ']],
			'no artist'      => [['artist_credit' => []]],
			'invalid credit' => [['artist_credit' => ['Rose Gray']]],
		];
	}

	#[DataProvider('dataUnusableTrack')]
	public function testUnusableTrackReturnsEmptyArray(array $fields): void
	{
		$track = array_key_exists('id', $fields) ? $fields : $this->track($fields);

		self::assertSame([], (new FunkwhaleTrackParser())->parse($track));
	}
}
