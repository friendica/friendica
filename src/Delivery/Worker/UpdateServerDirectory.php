<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Queue\Worker;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Server\GServer;
use Friendica\Base\Network\HTTPClient\Client\HttpClientAccept;
use Friendica\Base\Network\HTTPClient\Client\HttpClientRequest;

class UpdateServerDirectory
{
	// Platforms that provide a list of their groups
	public const GROUP_PLATFORMS = ['lemmy', 'piefed', 'nodebb'];

	// Platforms that provide a list of their video channels via the PeerTube API
	public const PEERTUBE_PLATFORMS = ['peertube'];

	/**
	 * Query the given server for their users
	 *
	 * @param array $gserver Server record
	 */
	public static function execute(array $gserver)
	{
		// Groups and video channels are only queried on demand, so this doesn't depend on the discovery setting
		if (in_array($gserver['platform'] ?? '', array_merge(self::GROUP_PLATFORMS, self::PEERTUBE_PLATFORMS))) {
			self::discoverGroups($gserver);
			return;
		}

		if (!DI::config()->get('system', 'poco_discovery')) {
			return;
		}

		if ($gserver['directory-type'] == GServer::DT_MASTODON) {
			self::discoverMastodonDirectory($gserver);
		} elseif (!empty($gserver['poco'])) {
			self::discoverPoCo($gserver);
		}
	}

	private static function discoverPoCo(array $gserver)
	{
		$result = DI::httpClient()->fetch($gserver['poco'] . '?fields=urls', HttpClientAccept::JSON, 0, '', HttpClientRequest::SERVERDISCOVER);
		if (empty($result)) {
			DI::logger()->info('Empty result', ['url' => $gserver['url']]);
			return;
		}

		$contacts = json_decode($result, true);
		if (empty($contacts['entry'])) {
			DI::logger()->info('No contacts', ['url' => $gserver['url']]);
			return;
		}

		DI::logger()->info('PoCo discovery started', ['poco' => $gserver['poco']]);

		$urls = [];
		foreach (array_column($contacts['entry'], 'urls') as $url_entries) {
			foreach ($url_entries as $url_entry) {
				if (empty($url_entry['type']) || empty($url_entry['value'])) {
					continue;
				}
				if ($url_entry['type'] == 'profile') {
					$urls[] = $url_entry['value'];
				}
			}
		}

		$result = Contact::addByUrls($urls);

		DI::logger()->info('PoCo discovery ended', ['count' => $result['count'], 'added' => $result['added'], 'updated' => $result['updated'], 'unchanged' => $result['unchanged'], 'poco' => $gserver['poco']]);
	}

	private static function discoverMastodonDirectory(array $gserver)
	{
		$result = DI::httpClient()->fetch($gserver['url'] . '/api/v1/directory?order=new&local=true&limit=200&offset=0', HttpClientAccept::JSON, 0, '', HttpClientRequest::SERVERDISCOVER);
		if (empty($result)) {
			DI::logger()->info('Empty result', ['url' => $gserver['url']]);
			return;
		}

		$accounts = json_decode($result, true);
		if (!is_array($accounts)) {
			DI::logger()->info('No contacts', ['url' => $gserver['url']]);
			return;
		}

		DI::logger()->info('Account discovery started', ['url' => $gserver['url']]);

		$urls = [];
		foreach ($accounts as $account) {
			if (!empty($account['url'])) {
				$urls[] = $account['url'];
			}
		}

		$result = Contact::addByUrls($urls);

		DI::logger()->info('Account discovery ended', ['count' => $result['count'], 'added' => $result['added'], 'updated' => $result['updated'], 'unchanged' => $result['unchanged'], 'url' => $gserver['url']]);
	}

	private static function discoverGroups(array $gserver)
	{
		DI::logger()->info('Group discovery started', ['url' => $gserver['url'], 'platform' => $gserver['platform']]);

		if ($gserver['platform'] === 'lemmy') {
			$urls = self::getLemmyGroups($gserver['url'], '/api/v4/community/list?type_=local&sort=active_monthly');
			if (empty($urls)) {
				$urls = self::getLemmyGroups($gserver['url'], '/api/v3/community/list?type_=Local&sort=Active');
			}
		} elseif ($gserver['platform'] === 'piefed') {
			$urls = self::getLemmyGroups($gserver['url'], '/api/alpha/community/list?type_=Local&sort=Active');
		} elseif ($gserver['platform'] === 'peertube') {
			$urls = self::getPeerTubeChannels($gserver['url']);
		} else {
			$urls = self::getNodeBBGroups($gserver['url']);
		}

		foreach ($urls as $url) {
			Worker::add(Worker::PRIORITY_LOW, 'DiscoverGroup', $url);
		}

		DI::logger()->info('Group discovery ended', ['count' => count($urls), 'url' => $gserver['url']]);
	}

	/**
	 * Fetches the most active local groups from the Lemmy compatible API
	 *
	 * @param string $server   Server URL
	 * @param string $endpoint API endpoint with the query for type and sort order
	 *
	 * @return array Profile URLs of the groups
	 */
	private static function getLemmyGroups(string $server, string $endpoint): array
	{
		$host = parse_url($server, PHP_URL_HOST);
		$data = self::fetchDirectory($server . $endpoint . '&limit=50');

		$urls = [];
		foreach ($data['communities'] ?? $data['items'] ?? [] as $entry) {
			$community = $entry['community'] ?? [];

			$actor = $community['actor_id'] ?? $community['ap_id'] ?? '';
			if (empty($actor) || !empty($community['deleted']) || !empty($community['removed'])) {
				continue;
			}

			// Local only communities aren't federated ("LocalOnly" in Lemmy 0.19, "local_only_public" and "local_only_private" in Lemmy 1.0)
			if (str_starts_with(strtolower($community['visibility'] ?? ''), 'local')) {
				continue;
			}

			if (parse_url((string) $actor, PHP_URL_HOST) !== $host) {
				continue;
			}

			$urls[] = $actor;
		}

		return $urls;
	}

	/**
	 * Fetches the most recently updated local video channels of a PeerTube server
	 *
	 * @param string $server Server URL
	 *
	 * @return array Profile URLs of the channels
	 */
	private static function getPeerTubeChannels(string $server): array
	{
		$host = parse_url($server, PHP_URL_HOST);
		$data = self::fetchDirectory($server . '/api/v1/video-channels?sort=-updatedAt&count=100');

		$urls = [];
		foreach ($data['data'] ?? [] as $channel) {
			$url = $channel['url'] ?? '';
			if (empty($url) || ($channel['host'] ?? $host) !== $host || parse_url((string) $url, PHP_URL_HOST) !== $host) {
				continue;
			}

			$urls[] = $url;
		}

		return $urls;
	}

	/**
	 * Fetches the categories of a NodeBB server
	 *
	 * @param string $url Server URL
	 *
	 * @return array Profile URLs of the categories
	 */
	private static function getNodeBBGroups(string $url): array
	{
		return self::getNodeBBCategories(self::fetchDirectory($url . '/api/categories')['categories'] ?? [], $url);
	}

	/**
	 * Fetches a list of groups or channels from the API of a server
	 *
	 * @param string $url API URL
	 *
	 * @return array Decoded JSON response, empty on failure
	 */
	private static function fetchDirectory(string $url): array
	{
		$result = DI::httpClient()->fetch($url, HttpClientAccept::JSON, 0, '', HttpClientRequest::SERVERDISCOVER);

		$data = json_decode($result, true);

		return is_array($data) ? $data : [];
	}

	private static function getNodeBBCategories(array $categories, string $url): array
	{
		$urls = [];
		foreach ($categories as $category) {
			// Link categories only point to external pages, sections only structure the list
			if (!empty($category['cid']) && empty($category['link']) && empty($category['isSection'])) {
				$urls[] = $url . '/category/' . $category['cid'];
			}

			$urls = array_merge($urls, self::getNodeBBCategories($category['children'] ?? [], $url));
		}

		return $urls;
	}
}
