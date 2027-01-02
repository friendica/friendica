<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Federation;

use Friendica\Federation\Platform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlatformTest extends TestCase
{
	public static function dataServerNames(): array
	{
		return [
			'known'     => ['Mastodon', 'mastodon', 'Mastodon'],
			'alias'     => ['friendika', 'friendica', 'Friendica'],
			'part'      => ['nextcloud social', 'nextcloud', 'Nextcloud'],
			'project'   => ['streams', 'nomad', 'Nomad projects (Mistpark, Osada, Roadhouse, Streams, Zap)'],
			'unknown'   => ['Some Server', 'some server', 'some server'],
			'non-latin' => ['ΜPub', 'μpub', 'μpub'],
		];
	}

	#[DataProvider('dataServerNames')]
	public function testServerName(string $serverName, string $key, string $name): void
	{
		$platform = Platform::fromServerName($serverName);

		self::assertSame($key, $platform->key);
		self::assertSame($name, $platform->getName());
	}

	public static function dataVersions(): array
	{
		return [
			'release'             => ['mastodon', '4.5.2', '4.5', '4.5.2'],
			'fork'                => ['mastodon', '4.2.1+whippyEdition', '4.2', '4.2.1'],
			'development'         => ['akkoma', '3.13.3-197-g2b9109a6', '3.13', '3.13.3'],
			'compatible'          => ['pleroma', '2.7.2 (compatible; Pleroma 2.5.1-3-gabcdef)', '2.5', '2.5.1'],
			'friendica candidate' => ['friendica', '2026.08-rc', '2026.08', '2026.08-rc'],
			'friendica database'  => ['friendica', '3.5.1234', '3.5', '3.5'],
			'project'             => ['streams', '24.10.1', 'streams 24.10', 'streams 24.10.1'],
			'single number'       => ['wordpress', '7', '7', '7'],
			'missing'             => ['wordpress', '', '', ''],
			'missing in project'  => ['streams', '', 'streams', 'streams'],
			'no number'           => ['mastodon', 'unknown', '', ''],
		];
	}

	#[DataProvider('dataVersions')]
	public function testVersion(string $serverName, string $version, string $series, string $release): void
	{
		$platform = Platform::fromServerName($serverName);

		self::assertSame($series, $platform->formatVersionSeries($serverName, $version));
		self::assertSame($release, $platform->formatVersion($serverName, $version));
	}
}
