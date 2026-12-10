<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Protocol\ActivityPub;

/**
 * Reads the track data out of a Funkwhale "Track" object
 *
 * The object has to be the unprocessed JSON. The artist credits aren't defined in the Funkwhale
 * JSON-LD context, so they wouldn't survive the JSON-LD compaction.
 *
 * @see https://docs.funkwhale.audio/developer/federation/index.html
 * @see TrackSerializer::to_representation() in funkwhale_api/federation/serializers.py
 */
final class FunkwhaleTrackParser
{
	/**
	 * @param array $track Decoded Funkwhale "Track" object
	 * @return array{artist?: string, title?: string, album?: ?string, musicbrainz-id?: ?string} Empty when the object isn't a usable track
	 */
	public function parse(array $track): array
	{
		if (($track['type'] ?? '') !== 'Track') {
			return [];
		}

		$title  = is_string($track['name'] ?? null) ? $track['name'] : '';
		$artist = $this->getArtist($track);
		if ((trim($title) === '') || (trim($artist) === '')) {
			return [];
		}

		return [
			'artist'         => $artist,
			'title'          => $title,
			'album'          => is_string($track['album']['name'] ?? null) ? $track['album']['name'] : null,
			'musicbrainz-id' => is_string($track['musicbrainzId'] ?? null) ? $track['musicbrainzId'] : null,
		];
	}

	/**
	 * Funkwhale 1.4 and later send a list of artist credits (e.g. "Artist A" with the join phrase " feat. " and "Artist B"),
	 * ordered by their index, older versions a list of artists.
	 */
	private function getArtist(array $track): string
	{
		$artist = '';

		if (is_array($track['artist_credit'] ?? null)) {
			$credits = array_filter($track['artist_credit'], is_array(...));
			usort($credits, fn (array $a, array $b): int => (int) ($a['index'] ?? 0) <=> (int) ($b['index'] ?? 0));

			foreach ($credits as $credit) {
				$name = is_string($credit['credit'] ?? null) && (trim($credit['credit']) !== '') ? $credit['credit'] : ($credit['artist']['name'] ?? '');
				if (!is_string($name) || (trim($name) === '')) {
					continue;
				}

				$artist .= $name . (is_string($credit['joinphrase'] ?? null) ? $credit['joinphrase'] : '');
			}
			return $artist;
		}

		if (is_array($track['artists'] ?? null)) {
			$names = [];
			foreach ($track['artists'] as $entry) {
				if (is_array($entry) && is_string($entry['name'] ?? null) && (trim($entry['name']) !== '')) {
					$names[] = $entry['name'];
				}
			}
			$artist = implode(', ', $names);
		}

		return $artist;
	}
}
