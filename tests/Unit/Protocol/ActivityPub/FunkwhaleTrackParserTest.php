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
	 * Track as it is returned by JsonLD::compact
	 *
	 * @see TrackSerializer::to_representation() in funkwhale_api/federation/serializers.py
	 */
	private function track(array $fields = []): array
	{
		return array_merge([
			'@id'              => 'https://funkwhale.example/federation/music/tracks/5355f8b7-bbcc-4285-9c13-d21748084cc1',
			'@type'            => 'fw:Track',
			'as:name'          => 'Blink Twice',
			'fw:position'      => ['@type' => 'http://www.w3.org/2001/XMLSchema#nonNegativeInteger', '@value' => 3],
			'as:published'     => ['@type' => 'http://www.w3.org/2001/XMLSchema#dateTime', '@value' => '2026-12-05T10:06:17.247158Z'],
			'fw:musicbrainzId' => '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e',
			'fw:artist_credit' => ['@list' => [
				$this->credit('Rose Gray', ' feat. ', 0),
				$this->credit('Jamie T', '', 1),
			]],
			'fw:album' => [
				'@id'     => 'https://funkwhale.example/federation/music/albums/aebd2be4-49a1-4ef5-aadf-27bff1001d4d',
				'@type'   => 'fw:Album',
				'as:name' => 'Louder, Please',
			],
		], $fields);
	}

	private function credit(string $credit, string $joinphrase, int $index): array
	{
		return [
			'@type'         => 'fw:ArtistCredit',
			'fw:artist'     => ['@type' => 'fw:Artist', 'as:name' => $credit],
			'fw:credit'     => ['@type' => 'http://www.w3.org/2001/XMLSchema#string', '@value' => $credit],
			'fw:joinphrase' => ['@type' => 'http://www.w3.org/2001/XMLSchema#string', '@value' => $joinphrase],
			'fw:index'      => ['@type' => 'http://www.w3.org/2001/XMLSchema#nonNegativeInteger', '@value' => $index],
		];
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

		$track['fw:artist_credit']['@list'] = array_reverse($track['fw:artist_credit']['@list']);

		self::assertSame('Rose Gray feat. Jamie T', (new FunkwhaleTrackParser())->parse($track)['artist']);
	}

	public function testSingleArtistCreditWithoutListIsParsed(): void
	{
		$track = $this->track(['fw:artist_credit' => $this->credit('Rose Gray', '', 0)]);

		self::assertSame('Rose Gray', (new FunkwhaleTrackParser())->parse($track)['artist']);
	}

	public function testArtistNameIsUsedWithoutCredit(): void
	{
		$credit = $this->credit('Rose Gray', '', 0);
		unset($credit['fw:credit']);

		$track = $this->track(['fw:artist_credit' => ['@list' => [$credit]]]);

		self::assertSame('Rose Gray', (new FunkwhaleTrackParser())->parse($track)['artist']);
	}

	public function testArtistsOfOlderVersionsAreParsed(): void
	{
		$track = $this->track(['fw:artists' => ['@list' => [['@type' => 'fw:Artist', 'as:name' => 'Rose Gray'], ['@type' => 'fw:Artist', 'as:name' => 'Jamie T']]]]);
		unset($track['fw:artist_credit']);

		self::assertSame('Rose Gray, Jamie T', (new FunkwhaleTrackParser())->parse($track)['artist']);
	}

	public function testReferencedAlbumAndMissingMusicBrainzIdAreNull(): void
	{
		$track = $this->track(['fw:album' => ['@id' => 'https://funkwhale.example/federation/music/albums/aebd2be4-49a1-4ef5-aadf-27bff1001d4d']]);
		unset($track['fw:musicbrainzId']);

		$listen = (new FunkwhaleTrackParser())->parse($track);
		self::assertNull($listen['album']);
		self::assertNull($listen['musicbrainz-id']);
	}

	public static function dataUnusableTrack(): array
	{
		return [
			'reference only' => [['@type' => 'fw:Track', '@id' => 'https://funkwhale.example/federation/music/tracks/1']],
			'other type'     => [['@type' => 'as:Audio']],
			'no title'       => [['as:name' => ' ']],
			'no artist'      => [['fw:artist_credit' => ['@list' => []]]],
			'invalid credit' => [['fw:artist_credit' => ['@list' => ['Rose Gray']]]],
		];
	}

	#[DataProvider('dataUnusableTrack')]
	public function testUnusableTrackReturnsEmptyArray(array $fields): void
	{
		$track = array_key_exists('@id', $fields) ? $fields : $this->track($fields);

		self::assertSame([], (new FunkwhaleTrackParser())->parse($track));
	}
}
