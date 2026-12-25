<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Feature\Listen;

/**
 * Track data as it is received in a listen activity, before any normalisation
 */
final readonly class TrackMetadata
{
	/**
	 * @param string  $artist        Artist
	 * @param string  $title         Title of the track
	 * @param ?string $album         Album
	 * @param ?int    $length        Length of the track in milliseconds
	 * @param ?string $musicbrainzId MusicBrainz recording id
	 */
	public function __construct(
		public string $artist,
		public string $title,
		public ?string $album = null,
		public ?int $length = null,
		public ?string $musicbrainzId = null,
	) {}

	/**
	 * Hash that identifies the track independent of upper and lower case and surrounding whitespace
	 *
	 * The length and the MusicBrainz id aren't part of the hash, since not every source provides them
	 * and the length differs between sources for the same track.
	 *
	 * @return string SHA-256 hash in hexadecimal notation
	 */
	public function hash(): string
	{
		$parts = array_map(fn (string $part): string => mb_strtolower(trim($part)), [$this->artist, $this->title, $this->album ?? '']);

		return hash('sha256', implode("\n", $parts));
	}
}
