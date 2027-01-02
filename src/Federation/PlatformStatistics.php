<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Federation;

use Friendica\Federation\Repository\GServerStatistics;
use Friendica\Util\DateTimeFormat;
use Psr\Clock\ClockInterface;

/**
 * Statistics about the known servers, grouped by their platform
 */
final readonly class PlatformStatistics
{
	/** Servers without contact in this period could have vanished without being noticed */
	public const ACTIVE_DAYS = 180;

	/** Below this number of active users a server can have fewer posts than active users */
	private const MIN_USERS_FOR_CHECK = 1000;

	public function __construct(
		private GServerStatistics $statistics,
		private ClockInterface $clock,
	) {}

	/**
	 * @param bool $all Include the servers that hadn't been reached lately
	 * @return array<string, array{names: string[], network: string, total: int, users: int, posts: int, month: int, halfyear: int, reporting: int}> Ordered by the number of servers
	 */
	public function getPlatforms(bool $all): array
	{
		$platforms = [];
		foreach ($this->statistics->selectPlatforms($this->getSince($all)) as $row) {
			$key  = Platform::fromServerName($row['platform'])->key;
			$name = $row['platform'];
			unset($row['platform']);

			if (!isset($platforms[$key])) {
				$platforms[$key] = ['names' => [$name]] + $row;
				continue;
			}

			$platforms[$key]['names'][] = $name;
			$platforms[$key]['network'] = min($platforms[$key]['network'], $row['network']);
			foreach (['total', 'users', 'posts', 'month', 'halfyear', 'reporting'] as $field) {
				$platforms[$key][$field] += $row[$field];
			}
		}

		uasort($platforms, fn (array $a, array $b): int => $b['total'] <=> $a['total']);

		return $platforms;
	}

	/**
	 * Servers and active users per version series and per version, newest version first
	 *
	 * @param string[] $names
	 * @return array{series: array<string, array{total: int, month: int}>, versions: array<string, array{total: int, month: int}>}
	 */
	public function getVersions(Platform $platform, array $names, bool $all): array
	{
		$series   = [];
		$versions = [];
		foreach ($this->statistics->selectVersions($names, $this->getSince($all)) as $row) {
			$this->addVersion($series, $platform->formatVersionSeries($row['platform'], $row['version']), $row);
			$this->addVersion($versions, $platform->formatVersion($row['platform'], $row['version']), $row);
		}

		$newestFirst = fn (int|string $a, int|string $b): int => version_compare((string) $b, (string) $a);
		uksort($series, $newestFirst);
		uksort($versions, $newestFirst);

		return ['series' => $series, 'versions' => $versions];
	}

	/**
	 * @param string[] $names
	 * @return array<int, int> Number of servers with up to 10^key registered users
	 */
	public function getSizes(array $names, bool $all): array
	{
		return $this->statistics->selectSizes($names, $this->getSince($all));
	}

	/**
	 * @param string[] $names
	 * @return array<int, int> Number of newly discovered servers per year, without gaps
	 */
	public function getYears(array $names, bool $all): array
	{
		$years = $this->statistics->selectYears($names, $this->getSince($all));
		if (!$years) {
			return [];
		}

		$years += array_fill_keys(range(min(array_keys($years)), max(array_keys($years))), 0);
		ksort($years);

		return $years;
	}

	/**
	 * @param string[] $names
	 * @return array<int, int> Number of servers by their register policy
	 */
	public function getRegisterPolicies(array $names, bool $all): array
	{
		return $this->statistics->selectRegisterPolicies($names, $this->getSince($all));
	}

	/**
	 * @param string[] $names
	 * @return list<array{url: string, site_name: string, version: string, last_contact: string, users: int, month: int|null, posts: int|null, implausible: bool}>
	 */
	public function getLargestServers(array $names, bool $all, int $limit): array
	{
		$servers = [];
		foreach ($this->statistics->selectLargest($names, $this->getSince($all), $limit) as $server) {
			$servers[] = $server + ['implausible' => $this->isImplausible($server)];
		}

		return $servers;
	}

	/**
	 * Some servers report invented numbers, like many active users that never wrote anything
	 */
	private function isImplausible(array $server): bool
	{
		if ($server['month'] === null) {
			return false;
		}

		return $server['month'] > $server['users']
			|| ($server['month'] >= self::MIN_USERS_FOR_CHECK && $server['posts'] !== null && $server['posts'] < $server['month']);
	}

	private function addVersion(array &$versions, string $version, array $row): void
	{
		$versions[$version] ??= ['total' => 0, 'month' => 0];
		$versions[$version]['total'] += $row['total'];
		$versions[$version]['month'] += $row['month'];
	}

	private function getSince(bool $all): ?string
	{
		if ($all) {
			return null;
		}

		return $this->clock->now()->modify('-' . self::ACTIVE_DAYS . ' days')->setTimezone(new \DateTimeZone('UTC'))->format(DateTimeFormat::MYSQL);
	}
}
