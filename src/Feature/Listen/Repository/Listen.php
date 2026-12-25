<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Feature\Listen\Repository;

use Friendica\Base\Database\Database;
use Friendica\Base\Database\Definition\DbaDefinition;
use Friendica\Feature\Listen\TrackMetadata;
use Friendica\Base\Util\DateTimeFormat;
use Psr\Clock\ClockInterface;

/**
 * Listen activities ("listen") and the tracks they refer to ("listen-track")
 *
 * A listen is identified by the uri-id of its activity. Listens of the same track share
 * one "listen-track" row, so that the tracks can later be normalised once per track.
 */
class Listen
{
	public function __construct(
		private readonly Database $database,
		private readonly DbaDefinition $definition,
		private readonly ClockInterface $clock,
	) {}

	/**
	 * Store a listen activity
	 *
	 * @param int           $uriId    Id of the item-uri table entry of the listen activity
	 * @param int           $authorId Public contact id (uid=0) of the listener
	 * @param TrackMetadata $track    Track data as received
	 * @param string        $created  Date when the track had been listened to
	 * @return bool false if the listen already existed or the track couldn't be stored
	 * @throws \Exception
	 */
	public function insert(int $uriId, int $authorId, TrackMetadata $track, string $created): bool
	{
		$trackId = $this->getTrackId($track);
		if ($trackId === 0) {
			return false;
		}

		return $this->database->insert('listen', [
			'uri-id'    => $uriId,
			'author-id' => $authorId,
			'track-id'  => $trackId,
			'created'   => $created,
			'received'  => $this->clock->now()->format(DateTimeFormat::MYSQL),
		], Database::INSERT_IGNORE);
	}

	/**
	 * @param int $authorId Public contact id (uid=0) of the listener
	 * @throws \Exception
	 */
	public function hasListens(int $authorId): bool
	{
		return $this->database->exists('listen', ['author-id' => $authorId]);
	}

	/**
	 * Tracks a contact listened to, newest first
	 *
	 * @param int $authorId Public contact id (uid=0) of the listener
	 * @param int $start    Number of listens to skip
	 * @param int $limit    Maximum number of listens
	 * @return array<int, array{artist: string, title: string, album: ?string, length: ?int, created: string}>
	 * @throws \Exception
	 */
	public function getRecent(int $authorId, int $start, int $limit): array
	{
		$listens = $this->database->p(
			"SELECT `listen-track`.`artist`, `listen-track`.`title`, `listen-track`.`album`, `listen-track`.`length`, `listen`.`created`
				FROM `listen` INNER JOIN `listen-track` ON `listen-track`.`id` = `listen`.`track-id`
				WHERE `listen`.`author-id` = ? ORDER BY `listen`.`created` DESC LIMIT ?, ?",
			$authorId,
			$start,
			$limit,
		);

		$tracks = [];
		while ($listen = $this->database->fetch($listens)) {
			$tracks[] = [
				'artist'  => $listen['artist'],
				'title'   => $listen['title'],
				'album'   => $listen['album'],
				'length'  => isset($listen['length']) ? (int) $listen['length'] : null,
				'created' => $listen['created'],
			];
		}
		$this->database->close($listens);

		return $tracks;
	}

	/**
	 * Fetch the id of the track, the track is created when it doesn't exist
	 *
	 * @return int Id of the listen-track table entry, 0 on failure
	 * @throws \Exception
	 */
	private function getTrackId(TrackMetadata $track): int
	{
		$hash = $track->hash();

		$fields = $this->definition->truncateFieldsForTable('listen-track', [
			'hash'           => $hash,
			'artist'         => $track->artist,
			'title'          => $track->title,
			'album'          => $track->album,
			'length'         => $track->length,
			'musicbrainz-id' => $track->musicbrainzId,
			'created'        => $this->clock->now()->format(DateTimeFormat::MYSQL),
		]);

		$this->database->insert('listen-track', $fields, Database::INSERT_IGNORE);

		$row = $this->database->selectFirst('listen-track', ['id', 'musicbrainz-id'], ['hash' => $hash]);
		if (empty($row['id'])) {
			return 0;
		}

		// The track could have been stored before by a source that doesn't provide the MusicBrainz id
		if (($track->musicbrainzId !== null) && ($row['musicbrainz-id'] === null)) {
			$this->database->update('listen-track', ['musicbrainz-id' => $track->musicbrainzId], ['id' => $row['id'], 'musicbrainz-id' => null]);
		}

		return (int) $row['id'];
	}
}
