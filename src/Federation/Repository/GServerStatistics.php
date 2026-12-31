<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Federation\Repository;

use Friendica\Core\Protocol;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\GServer;

/**
 * Aggregated data about the known servers
 *
 * The parameter $since limits all queries to servers that had been reached after that date.
 */
final readonly class GServerStatistics
{
	public function __construct(private Database $db) {}

	/**
	 * @return list<array{platform: string, network: string, total: int, users: int, posts: int, month: int, halfyear: int, reporting: int}>
	 */
	public function selectPlatforms(?string $since): array
	{
		return $this->select(
			"`platform`, MIN(`network`) AS `network`, COUNT(*) AS `total`, SUM(`registered-users`) AS `users`,
			SUM(COALESCE(`local-posts`, 0) + COALESCE(`local-comments`, 0)) AS `posts`,
			SUM(COALESCE(`active-month-users`, `active-week-users`, 0)) AS `month`,
			SUM(COALESCE(`active-halfyear-users`, `active-week-users`, 0)) AS `halfyear`,
			COUNT(COALESCE(`active-month-users`, `active-week-users`)) AS `reporting`",
			'GROUP BY `platform`',
			['total', 'users', 'posts', 'month', 'halfyear', 'reporting'],
			$since,
		);
	}

	/**
	 * @param string[] $names Platform names like they are stored in the table
	 * @return list<array{platform: string, version: string, total: int, month: int}>
	 */
	public function selectVersions(array $names, ?string $since): array
	{
		return $this->select(
			"`platform`, `version`, COUNT(*) AS `total`, SUM(COALESCE(`active-month-users`, `active-week-users`, 0)) AS `month`",
			'GROUP BY `platform`, `version`',
			['total', 'month'],
			$since,
			$names,
		);
	}

	/**
	 * Number of servers by size, the key n stands for up to 10^n registered users
	 *
	 * @param string[] $names
	 * @return array<int, int>
	 */
	public function selectSizes(array $names, ?string $since): array
	{
		$rows = $this->select(
			"CEIL(LOG10(`registered-users`)) AS `size`, COUNT(*) AS `total`",
			'AND `registered-users` > 0 GROUP BY `size` ORDER BY `size`',
			['size', 'total'],
			$since,
			$names,
		);

		return array_column($rows, 'total', 'size');
	}

	/**
	 * Number of servers by the year in which this node got to know them
	 *
	 * @param string[] $names
	 * @return array<int, int>
	 */
	public function selectYears(array $names, ?string $since): array
	{
		$rows = $this->select(
			"YEAR(`created`) AS `year`, COUNT(*) AS `total`",
			"AND `created` > '" . DBA::NULL_DATETIME . "' GROUP BY `year` ORDER BY `year`",
			['year', 'total'],
			$since,
			$names,
		);

		return array_column($rows, 'total', 'year');
	}

	/**
	 * @param string[] $names
	 * @return array<int, int> Number of servers by their register policy
	 */
	public function selectRegisterPolicies(array $names, ?string $since): array
	{
		$rows = $this->select(
			"`register_policy` AS `policy`, COUNT(*) AS `total`",
			'GROUP BY `register_policy`',
			['policy', 'total'],
			$since,
			$names,
		);

		return array_column($rows, 'total', 'policy');
	}

	/**
	 * The servers with the most active users
	 *
	 * @param string[] $names
	 * @return list<array{url: string, site_name: string, version: string, last_contact: string, users: int, month: int|null, posts: int|null}>
	 */
	public function selectLargest(array $names, ?string $since, int $limit): array
	{
		return $this->select(
			"`url`, `site_name`, `version`, `last_contact`, `registered-users` AS `users`,
			COALESCE(`active-month-users`, `active-week-users`) AS `month`, `local-posts` AS `posts`",
			'ORDER BY `month` DESC, `users` DESC LIMIT ' . $limit,
			['users', 'month', 'posts'],
			$since,
			$names,
		);
	}

	/**
	 * @param string[] $integers Columns that have to be converted, since the database returns sums as strings
	 * @param string[] $names
	 */
	private function select(string $fields, string $suffix, array $integers, ?string $since, array $names = []): array
	{
		$condition  = "NOT `failed` AND `platform` != ? AND `detection-method` != ? AND NOT `network` IN (?, ?)";
		$parameters = ['', GServer::DETECT_MANUAL, Protocol::PHANTOM, Protocol::FEED];

		if ($since !== null) {
			$condition .= " AND `last_contact` > ?";
			$parameters[] = $since;
		}

		if ($names) {
			$condition .= " AND `platform` IN (" . implode(', ', array_fill(0, count($names), '?')) . ")";
			array_push($parameters, ...$names);
		}

		$rows   = [];
		$result = $this->db->p("SELECT " . $fields . " FROM `gserver` WHERE " . $condition . " " . $suffix, ...$parameters);
		while ($row = $this->db->fetch($result)) {
			foreach ($integers as $field) {
				$row[$field] = $row[$field] === null ? null : (int) $row[$field];
			}
			$rows[] = $row;
		}
		$this->db->close($result);

		return $rows;
	}
}
