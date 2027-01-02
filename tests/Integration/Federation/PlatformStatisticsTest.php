<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Federation;

use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\Federation\Platform;
use Friendica\Federation\PlatformStatistics;
use Friendica\Model\GServer;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;

final class PlatformStatisticsTest extends FixtureTestCase
{
	private PlatformStatistics $statistics;

	protected function setUp(): void
	{
		parent::setUp();

		$this->statistics = $this->dice->create(PlatformStatistics::class);
	}

	private function createServer(string $platform, array $fields = []): void
	{
		$url = 'https://' . uniqid() . '.example';
		DBA::insert('gserver', $fields + [
			'url'              => $url,
			'nurl'             => $url,
			'platform'         => $platform,
			'version'          => '1.2.3',
			'network'          => Protocol::ACTIVITYPUB,
			'detection-method' => GServer::DETECT_NODEINFO_20,
			'failed'           => false,
			'created'          => '2024-05-01 00:00:00',
			'last_contact'     => DateTimeFormat::utcNow(),
			'registered-users' => 1,
		]);
	}

	public function testPlatformsAreMerged(): void
	{
		$this->createServer('streams', ['registered-users' => 5, 'active-month-users' => 3]);
		$this->createServer('zap', ['registered-users' => 7]);
		$this->createServer('zap', ['failed' => true]);

		$platform = $this->statistics->getPlatforms(false)['nomad'];

		self::assertEqualsCanonicalizing(['streams', 'zap'], $platform['names']);
		self::assertSame(2, $platform['total']);
		self::assertSame(12, $platform['users']);
		self::assertSame(3, $platform['month']);
		self::assertSame(1, $platform['reporting']);
	}

	public function testOnlyRecentlyReachedServersAreActive(): void
	{
		$this->createServer('testware');
		$this->createServer('testware', ['last_contact' => DateTimeFormat::utc('now - 200 days')]);

		self::assertSame(1, $this->statistics->getPlatforms(false)['testware']['total']);
		self::assertSame(2, $this->statistics->getPlatforms(true)['testware']['total']);
	}

	public function testVersionsStartWithTheNewest(): void
	{
		foreach (['1.9.0', '1.10.0', '1.10.2', '1.10.2+fork'] as $version) {
			$this->createServer('testware', ['version' => $version]);
		}

		$versions = $this->statistics->getVersions(new Platform('testware'), ['testware'], false);

		self::assertSame(['1.10', '1.9'], array_map(strval(...), array_keys($versions['series'])));
		self::assertSame(3, $versions['series']['1.10']['total']);
		self::assertSame(['1.10.2', '1.10.0', '1.9.0'], array_keys($versions['versions']));
	}

	public function testSizesAndYears(): void
	{
		$this->createServer('testware', ['registered-users' => 1]);
		$this->createServer('testware', ['registered-users' => 10]);
		$this->createServer('testware', ['registered-users' => 11, 'created' => '2022-05-01 00:00:00']);

		self::assertSame([0 => 1, 1 => 1, 2 => 1], $this->statistics->getSizes(['testware'], false));
		self::assertSame([2022 => 1, 2023 => 0, 2024 => 2], $this->statistics->getYears(['testware'], false));
	}

	public function testImplausibleServersAreMarked(): void
	{
		$this->createServer('testware', ['registered-users' => 479002, 'active-month-users' => 479003, 'local-posts' => 20]);
		$this->createServer('testware', ['registered-users' => 5000, 'active-month-users' => 2000, 'local-posts' => 20]);
		$this->createServer('testware', ['registered-users' => 20, 'active-month-users' => 10, 'local-posts' => 2]);
		$this->createServer('testware', ['registered-users' => 20]);

		$servers = $this->statistics->getLargestServers(['testware'], false, 10);

		self::assertSame([true, true, false, false], array_column($servers, 'implausible'));
	}
}
