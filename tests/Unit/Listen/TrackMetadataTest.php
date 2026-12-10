<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Listen;

use Friendica\Feature\Listen\TrackMetadata;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrackMetadataTest extends TestCase
{
	public static function dataSameTrack(): array
	{
		return [
			'identical'      => [new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248)],
			'case'           => [new TrackMetadata('ROSE GRAY', 'blink twice', 'Blink twice', 200248)],
			'whitespace'     => [new TrackMetadata(' Rose Gray ', "Blink Twice\t", ' Blink Twice', 200248)],
			'other length'   => [new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 201000)],
			'missing length' => [new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice')],
			'musicbrainz id' => [new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248, '0f9fa2d8-1c5f-4a3e-9d55-6a1b9c3f6d2e')],
		];
	}

	#[DataProvider('dataSameTrack')]
	public function testSameTrackHasSameHash(TrackMetadata $track): void
	{
		self::assertSame((new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice', 200248))->hash(), $track->hash());
	}

	public static function dataOtherTrack(): array
	{
		return [
			'other artist'  => [new TrackMetadata('Rose Grey', 'Blink Twice', 'Blink Twice')],
			'other title'   => [new TrackMetadata('Rose Gray', 'Blink', 'Blink Twice')],
			'other album'   => [new TrackMetadata('Rose Gray', 'Blink Twice', 'Single')],
			'missing album' => [new TrackMetadata('Rose Gray', 'Blink Twice')],
		];
	}

	#[DataProvider('dataOtherTrack')]
	public function testOtherTrackHasOtherHash(TrackMetadata $track): void
	{
		self::assertNotSame((new TrackMetadata('Rose Gray', 'Blink Twice', 'Blink Twice'))->hash(), $track->hash());
	}

	public function testUmlautsAreLowercased(): void
	{
		self::assertSame((new TrackMetadata('Die Ärzte', 'Schrei nach Liebe'))->hash(), (new TrackMetadata('DIE ÄRZTE', 'SCHREI NACH LIEBE'))->hash());
	}
}
