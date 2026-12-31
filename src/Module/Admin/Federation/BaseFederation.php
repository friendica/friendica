<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Admin\Federation;

use Friendica\App;
use Friendica\Content\ContactSelector;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Federation\Platform as FederationPlatform;
use Friendica\Federation\PlatformStatistics;
use Friendica\Module\BaseAdmin;
use Friendica\Module\Response;
use Friendica\Util\Profiler;
use Friendica\Core\Theme;
use Psr\Log\LoggerInterface;

/**
 * Common parts of the federation statistics pages
 */
abstract class BaseFederation extends BaseAdmin
{
	/** Number of platforms that are listed on their own */
	protected const MAX_PLATFORMS = 50;

	public function __construct(
		L10n $l10n,
		App\BaseURL $baseUrl,
		App\Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		protected readonly App\Page $page,
		protected readonly IHandleUserSessions $session,
		protected readonly PlatformStatistics $statistics,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function registerChartScripts(): void
	{
		$this->page->registerFooterScript('view/asset/chart.js/dist/Chart.min.js');
		$this->page->registerFooterScript(Theme::getPathForFile('js/module/admin/federation.js'));
	}

	protected function formatNumber(int|float $number, int $decimals = 0): string
	{
		$formatter = new \NumberFormatter($this->l10n->getCurrentLang(), \NumberFormatter::DECIMAL);
		$formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);

		return (string) $formatter->format($number);
	}

	/**
	 * Tabs to switch between the recently reached and all known servers
	 */
	protected function getTabs(string $path, bool $all): array
	{
		return [
			[
				'id'    => 'federation-active-tab',
				'label' => $this->t('Recently reached'),
				'title' => $this->t('Only servers that had been reached in the last %d days', PlatformStatistics::ACTIVE_DAYS),
				'url'   => $path,
				'sel'   => $all ? '' : 'active',
			],
			[
				'id'    => 'federation-all-tab',
				'label' => $this->t('All known'),
				'title' => $this->t('Includes servers that this node had no contact with for a long time'),
				'url'   => $path . '?servers=all',
				'sel'   => $all ? 'active' : '',
			],
		];
	}

	protected function getPlatformUrl(string $key, bool $all): string
	{
		// A slash can't be part of a path element
		if (str_contains($key, '/')) {
			return '';
		}

		return 'admin/federation/' . rawurlencode($key) . ($all ? '?servers=all' : '');
	}

	/**
	 * @param array<string, array> $platforms Result of PlatformStatistics::getPlatforms()
	 * @param int                  $total     Number of servers of all platforms
	 */
	protected function getPlatformRows(array $platforms, int $total, bool $all): array
	{
		$rows = [];
		foreach ($platforms as $key => $platform) {
			$rows[] = [
				'name'  => (new FederationPlatform((string) $key))->getName(),
				'url'   => $this->getPlatformUrl((string) $key, $all),
				'svg'   => ContactSelector::networkToSVG($platform['network'], null, (string) $key, (int) $this->session->getLocalUserId()),
				'total' => $this->formatNumber($platform['total']),
				'share' => $this->formatNumber(100 * $platform['total'] / $total, 1),
				'users' => $this->formatNumber($platform['users']),
				'month' => $platform['reporting'] ? $this->formatNumber($platform['month']) : '',
				'posts' => $this->formatNumber($platform['posts']),
			];
		}

		return $rows;
	}

	/**
	 * @param array<int|string, int> $values Values by their label
	 */
	protected function getChart(string $title, array $values, bool $horizontal = true, array $urls = []): array
	{
		return [
			'title' => $title,
			// Every bar needs the same space, independent of their number
			'height' => $horizontal ? 60 + 26 * count($values) : 260,
			'data'   => json_encode([
				'type'   => $horizontal ? 'horizontalBar' : 'bar',
				'locale' => $this->l10n->getCurrentLang(),
				'labels' => array_map(strval(...), array_keys($values)),
				'values' => array_values($values),
				'urls'   => $urls,
			], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
		];
	}
}
