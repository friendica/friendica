<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Protocol\ActivityPub;

use Friendica\Base\Util\JsonLD;

/**
 * Reads the track data out of a Funkwhale "Track" object
 *
 * The object has to be compacted with JsonLD::compact.
 *
 * @see https://docs.funkwhale.audio/developer/federation/index.html
 * @see TrackSerializer::to_representation() in funkwhale_api/federation/serializers.py
 */
final class FunkwhaleTrackParser
{
	/**
	 * @param array $track Compacted Funkwhale "Track" object
	 * @return array{artist?: string, title?: string, album?: ?string, musicbrainz-id?: ?string} Empty when the object isn't a usable track
	 */
	public function parse(array $track): array
	{
		if (JsonLD::fetchElement($track, '@type') !== 'fw:Track') {
			return [];
		}

		$title  = $this->fetchString($track, 'as:name');
		$artist = $this->getArtist($track);
		if ((trim($title) === '') || (trim($artist) === '')) {
			return [];
		}

		$album = is_array($track['fw:album'] ?? null) ? $this->fetchString($track['fw:album'], 'as:name') : '';
		$mbid  = $this->fetchString($track, 'fw:musicbrainzId');

		return [
			'artist'         => $artist,
			'title'          => $title,
			'album'          => $album !== '' ? $album : null,
			'musicbrainz-id' => $mbid !== '' ? $mbid : null,
		];
	}

	/**
	 * Funkwhale 1.4 and later send a list of artist credits (e.g. "Artist A" with the join phrase " feat. " and "Artist B"),
	 * ordered by their index, older versions a list of artists.
	 */
	private function getArtist(array $track): string
	{
		$artist = '';

		if (isset($track['fw:artist_credit'])) {
			$credits = $this->fetchList($track, 'fw:artist_credit');
			usort($credits, fn (array $a, array $b): int => (int) JsonLD::fetchElement($a, 'fw:index', '@value') <=> (int) JsonLD::fetchElement($b, 'fw:index', '@value'));

			foreach ($credits as $credit) {
				$name = $this->fetchString($credit, 'fw:credit');
				if ((trim($name) === '') && is_array($credit['fw:artist'] ?? null)) {
					$name = $this->fetchString($credit['fw:artist'], 'as:name');
				}
				if (trim($name) === '') {
					continue;
				}

				$artist .= $name . $this->fetchString($credit, 'fw:joinphrase');
			}
			return $artist;
		}

		$names = [];
		foreach ($this->fetchList($track, 'fw:artists') as $entry) {
			$name = $this->fetchString($entry, 'as:name');
			if (trim($name) !== '') {
				$names[] = $name;
			}
		}

		return implode(', ', $names);
	}

	/**
	 * Fetches the nodes of an ordered list, the "@list" container is only present when the term is defined as one in the context
	 *
	 * @return array[]
	 */
	private function fetchList(array $data, string $element): array
	{
		$list = $data[$element]['@list'] ?? $data[$element] ?? [];
		if (!is_array($list)) {
			return [];
		}

		return array_values(array_filter(array_is_list($list) ? $list : [$list], is_array(...)));
	}

	private function fetchString(array $data, string $element): string
	{
		$value = JsonLD::fetchElement($data, $element, '@value');
		return is_string($value) ? $value : '';
	}
}
