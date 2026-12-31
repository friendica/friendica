<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Admin\Federation;

use Friendica\Core\Renderer;
use Friendica\Federation\Platform as FederationPlatform;

class Index extends BaseFederation
{
	private const MAX_CHART_BARS = 15;

	private const SORT_FIELDS = ['total', 'users', 'month', 'posts'];

	protected function content(array $request = []): string
	{
		parent::content();

		$all  = ($request['servers'] ?? '') === 'all';
		$sort = in_array($request['sort'] ?? '', self::SORT_FIELDS, true) ? $request['sort'] : 'total';

		$platforms = $this->statistics->getPlatforms($all);

		$sums = [];
		foreach (['total', 'users', 'month', 'halfyear', 'posts'] as $field) {
			$sums[$field] = array_sum(array_column($platforms, $field));
		}

		$listed = array_slice($platforms, 0, self::MAX_PLATFORMS, true);
		uasort($listed, fn (array $a, array $b): int => $b[$sort] <=> $a[$sort]);

		$labels = [
			'total' => $this->t('Servers'),
			'users' => $this->t('Registered users'),
			'month' => $this->t('Active users last month'),
			'posts' => $this->t('Posts and comments'),
		];

		$charts = [];
		foreach (['total', 'month'] as $field) {
			$charts[] = $this->getPlatformChart($labels[$field], $platforms, $field, $all);
		}

		$columns = [];
		foreach ($labels as $field => $label) {
			$query     = array_filter(['servers' => $all ? 'all' : '', 'sort' => $field]);
			$columns[] = [
				'label'  => $label,
				'url'    => 'admin/federation?' . http_build_query($query),
				'sorted' => $field === $sort,
			];
		}

		$this->registerChartScripts();

		$others = count($platforms) - count($listed);

		return Renderer::replaceMacros(Renderer::getMarkupTemplate('admin/federation/index.tpl'), [
			'$title' => $this->t('Administration'),
			'$page'  => $this->t('Federation Statistics'),
			'$intro' => $this->t('This page offers you some numbers to the known part of the federated social network your Friendica node is part of. These numbers are not complete but only reflect the part of the network your node is aware of.'),
			'$tabs'  => $this->getTabs('admin/federation', $all),
			'$more'  => $this->t('More'),
			'$facts' => [
				$this->t('Servers')                      => $this->formatNumber($sums['total']),
				$this->t('Platforms')                    => $this->formatNumber(count($platforms)),
				$this->t('Registered users')             => $this->formatNumber($sums['users']),
				$this->t('Active users last month')      => $this->formatNumber($sums['month']),
				$this->t('Active users last six months') => $this->formatNumber($sums['halfyear']),
				$this->t('Posts and comments')           => $this->formatNumber($sums['posts']),
			],
			'$charts'    => $charts,
			'$platform'  => $this->t('Platform'),
			'$share'     => $this->t('Share of servers'),
			'$columns'   => $columns,
			'$rows'      => $this->getPlatformRows($listed, $sums['total'], $all),
			'$others'    => $others > 0 ? $this->tt('%d more platform', '%d more platforms', $others) : '',
			'$othersurl' => $this->getPlatformUrl(FederationPlatform::OTHER, $all),
			'$empty'     => $this->t('No servers found.'),
		]);
	}

	private function getPlatformChart(string $title, array $platforms, string $field, bool $all): array
	{
		uasort($platforms, fn (array $a, array $b): int => $b[$field] <=> $a[$field]);

		$values = [];
		$urls   = [];
		foreach (array_slice($platforms, 0, self::MAX_CHART_BARS, true) as $key => $platform) {
			$values[(new FederationPlatform((string) $key))->getName()] = $platform[$field];

			$urls[] = $this->getPlatformUrl((string) $key, $all);
		}

		return $this->getChart($title, $values, true, $urls);
	}
}
