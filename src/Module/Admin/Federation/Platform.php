<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Admin\Federation;

use Friendica\Content\ContactSelector;
use Friendica\Core\Renderer;
use Friendica\Federation\Platform as FederationPlatform;
use Friendica\Module\Register;
use Friendica\Network\HTTPException;

class Platform extends BaseFederation
{
	private const MAX_CHART_BARS = 15;

	private const MAX_SERVERS = 25;

	protected function content(array $request = []): string
	{
		parent::content();

		$all       = ($request['servers'] ?? '') === 'all';
		$key       = mb_strtolower($this->parameters['platform']);
		$platforms = $this->statistics->getPlatforms($all);

		if ($key === FederationPlatform::OTHER) {
			return $this->getOtherPlatforms($platforms, $all);
		}

		$platform = new FederationPlatform($key);
		$empty    = '';

		if (!isset($platforms[$key])) {
			if ($all || !isset($this->statistics->getPlatforms(true)[$key])) {
				throw new HTTPException\NotFoundException($this->t('Unknown platform.'));
			}
			$empty = $this->t('No servers found.');
		}

		$vars = [
			'$title'    => $this->t('Administration'),
			'$page'     => $platform->getName(),
			'$overview' => $this->t('Federation Statistics'),
			'$back'     => 'admin/federation' . ($all ? '?servers=all' : ''),
			'$tabs'     => $this->getTabs($this->getPlatformUrl($key, false), $all),
			'$more'     => $this->t('More'),
			'$empty'    => $empty,
			'$svg'      => '',
		];

		if ($empty === '') {
			$vars = array_merge($vars, $this->getDetails($platform, $platforms[$key], $all));
			$this->registerChartScripts();
		}

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('admin/federation/platform.tpl'), $vars);
	}

	private function getDetails(FederationPlatform $platform, array $data, bool $all): array
	{
		$names    = $data['names'];
		$versions = $this->statistics->getVersions($platform, $names, $all);
		$policies = $this->statistics->getRegisterPolicies($names, $all);

		$facts = [
			$this->t('Servers')                      => $this->formatNumber($data['total']),
			$this->t('Registered users')             => $this->formatNumber($data['users']),
			$this->t('Active users last month')      => $this->formatNumber($data['month']),
			$this->t('Active users last six months') => $this->formatNumber($data['halfyear']),
			$this->t('Posts and comments')           => $this->formatNumber($data['posts']),
			$this->t('Users per server')             => $this->formatNumber($data['users'] / $data['total'], 1),
			$this->t('Open registration')            => $this->formatNumber($policies[Register::OPEN] ?? 0),
		];

		// Most platforms don't report this policy
		if (isset($policies[Register::APPROVE])) {
			$facts[$this->t('Registration with approval')] = $this->formatNumber($policies[Register::APPROVE]);
		}

		$sizes = [];
		foreach ($this->statistics->getSizes($names, $all) as $size => $total) {
			$sizes[$this->getSizeLabel($size)] = $total;
		}

		return [
			'$svg'       => ContactSelector::networkToSVG($data['network'], null, $platform->key, (int) $this->session->getLocalUserId()),
			'$facts'     => $facts,
			'$reporting' => $this->t('%1$s of %2$s servers report their active users.', $this->formatNumber($data['reporting']), $this->formatNumber($data['total'])),
			'$charts'    => array_filter([
				$this->getVersionChart($this->t('Servers by version'), $versions['series'], 'total'),
				$data['month'] ? $this->getVersionChart($this->t('Active users last month by version'), $versions['series'], 'month') : null,
				$this->getChart($this->t('Servers by registered users'), $sizes),
				$this->getChart($this->t('Newly discovered servers per year'), $this->statistics->getYears($names, $all), false),
			]),
			'$versions'       => $this->getVersionRows($versions['versions']),
			'$friendica'      => $platform->key === 'friendica',
			'$servers'        => $this->getServerRows($names, $all),
			'$versions_title' => $this->t('All versions'),
			'$servers_title'  => $this->t('Servers with the most active users'),
			'$implausible'    => $this->t('The reported numbers are implausible'),
			'$header'         => [
				'server'       => $this->t('Server'),
				'version'      => $this->t('Version'),
				'servers'      => $this->t('Servers'),
				'users'        => $this->t('Registered users'),
				'month'        => $this->t('Active users last month'),
				'last_contact' => $this->t('Last contact'),
			],
		];
	}

	/**
	 * List of all platforms that are too rare for the overview page
	 */
	private function getOtherPlatforms(array $platforms, bool $all): string
	{
		$total = array_sum(array_column($platforms, 'total'));

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('admin/federation/other.tpl'), [
			'$title'    => $this->t('Administration'),
			'$page'     => $this->t('Other platforms'),
			'$overview' => $this->t('Federation Statistics'),
			'$back'     => 'admin/federation' . ($all ? '?servers=all' : ''),
			'$tabs'     => $this->getTabs($this->getPlatformUrl(FederationPlatform::OTHER, false), $all),
			'$more'     => $this->t('More'),
			'$platform' => $this->t('Platform'),
			'$share'    => $this->t('Share of servers'),
			'$columns'  => [
				['label' => $this->t('Servers'), 'url' => '', 'sorted' => false],
				['label' => $this->t('Registered users'), 'url' => '', 'sorted' => false],
				['label' => $this->t('Active users last month'), 'url' => '', 'sorted' => false],
				['label' => $this->t('Posts and comments'), 'url' => '', 'sorted' => false],
			],
			'$rows'  => $this->getPlatformRows(array_slice($platforms, self::MAX_PLATFORMS, null, true), $total, $all),
			'$empty' => $this->t('No servers found.'),
		]);
	}

	private function getVersionChart(string $title, array $series, string $field): array
	{
		$values = array_map(fn (array $counts): int => $counts[$field], $series);

		// Keep the most used versions, but in the order of their release
		arsort($values);
		$mostUsed = array_slice($values, 0, self::MAX_CHART_BARS, true);

		$labelled = [];
		foreach (array_intersect_key($series, $mostUsed) as $version => $counts) {
			$labelled[$this->getVersionLabel((string) $version)] = $counts[$field];
		}

		return $this->getChart($title, $labelled);
	}

	private function getVersionRows(array $versions): array
	{
		$rows = [];
		foreach ($versions as $version => $counts) {
			$rows[] = [
				'version' => $this->getVersionLabel((string) $version),
				'total'   => $this->formatNumber($counts['total']),
				'month'   => $this->formatNumber($counts['month']),
			];
		}

		return $rows;
	}

	private function getServerRows(array $names, bool $all): array
	{
		$rows = [];
		foreach ($this->statistics->getLargestServers($names, $all, self::MAX_SERVERS) as $server) {
			$rows[] = [
				'url'          => $server['url'],
				'host'         => (string) preg_replace('#^https?://#', '', $server['url']),
				'name'         => $server['site_name'],
				'version'      => $server['version'],
				'users'        => $this->formatNumber($server['users']),
				'month'        => $server['month'] === null ? '' : $this->formatNumber($server['month']),
				'implausible'  => $server['implausible'],
				'last_contact' => $this->l10n->mediumDate($server['last_contact']),
			];
		}

		return $rows;
	}

	private function getVersionLabel(string $version): string
	{
		return $version === '' ? $this->t('unknown') : $version;
	}

	private function getSizeLabel(int $size): string
	{
		if ($size === 0) {
			return $this->formatNumber(1);
		}

		return $this->t('%1$s to %2$s', $this->formatNumber(10 ** ($size - 1) + 1), $this->formatNumber(10 ** $size));
	}
}
