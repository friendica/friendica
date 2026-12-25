<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Content\Contact\FollowDialog;
use Friendica\Delivery\Content\Contact\FollowTarget;
use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\Delivery\Content\Feed\PostPresenter;
use Friendica\Delivery\Content\GroupManager;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Delivery\Content\Text\Plaintext;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Contact\Contact;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Overview of the newest posts and of the RSS/Atom feeds the user is subscribed to
 */
class Feeds extends BaseModule
{
	// Number of posts in the preview of the newest posts
	private const LATEST = 5;

	// Number of posts per page when all posts are shown
	private const POSTS = 20;

	public function __construct(
		private readonly FeedManager $feedManager,
		private readonly PostPresenter $postPresenter,
		private readonly FollowDialog $followDialog,
		private readonly GroupManager $groupManager,
		private readonly IHandleUserSessions $session,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		$host   = (string) ($this->parameters['host'] ?? '');
		$return = 'feeds' . ($host !== '' ? '/' . rawurlencode($host) : '');

		self::checkFormSecurityTokenRedirectOnError($return, 'feeds');

		$this->feedManager->markAllSeen($uid, $host);

		$this->baseUrl->redirect($return);
	}

	protected function content(array $request = []): string
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		Nav::setSelected('feeds');
		$this->postPresenter->registerAssets();
		$this->followDialog->registerAssets();

		$filterHost = (string) ($this->parameters['host'] ?? '');
		$contacts   = $this->feedManager->getListByHost($uid, $filterHost);
		if ($filterHost !== '' && empty($contacts)) {
			throw new NotFoundException($this->t('Server not found.'));
		}

		$backLink = 'feeds' . ($filterHost !== '' ? '/' . rawurlencode($filterHost) : '');
		$pcids    = array_column($contacts, 'pid');
		$stats    = $this->feedManager->getFeedStats($uid, $pcids);

		$all      = !empty($request['all']);
		$paginate = '';
		if ($all) {
			$pager    = new Pager($this->l10n, $this->args->getQueryString(), self::POSTS);
			$uriIds   = $this->feedManager->getPostIds($uid, $pcids, $pager->getStart(), $pager->getItemsPerPage());
			$paginate = $pager->renderFull(array_sum(array_column($stats, 'posts')));
		} else {
			$uriIds = $this->feedManager->getUnseenPostIds($uid, $pcids, self::LATEST);
		}

		$posts = $this->postPresenter->getPosts($uid, $uriIds, $backLink);

		$servers = [];
		if (!$all) {
			$servers = $this->getServers($uid, $contacts, $stats, $filterHost !== '', $backLink);
		}

		$single = [];
		if ($filterHost !== '') {
			$contact = reset($contacts);
			$single  = $this->groupManager->getServerDescription($this->groupManager->getServers([$contact['gsid']])[$contact['gsid']] ?? [], parse_url((string) $contact['url'], PHP_URL_HOST) ?: $filterHost);
		}

		if ($single) {
			$title = $all ? $this->t('Newest posts on %s', $single['name']) : $single['name'];
		} else {
			$title = $all ? $this->t('Newest posts') : $this->t('Feeds');
		}

		$tpl = Renderer::getMarkupTemplate('feeds.tpl');
		return Renderer::replaceMacros($tpl, [
			'$title'        => $title,
			'$single'       => $single,
			'$all'          => $all,
			'$action'       => $backLink,
			'$latest_title' => $this->t('New posts'),
			'$show_all'     => array_sum(array_column($stats, 'posts')) > 0 ? $this->t('Show all') : '',
			'$feeds_title'  => $this->t('Feeds'),
			'$back'         => $this->t('Back'),
			'$mark_seen'    => $this->t('Mark all as seen'),
			'$form_token'   => self::getFormSecurityToken('feeds'),
			'$no_feeds'     => $this->t('You are not subscribed to any feeds.'),
			'$no_posts'     => $this->t('There are no posts yet.'),
			'$no_unseen'    => $this->t('There are no new posts.'),
			'$no_latest'    => $this->t('No posts yet'),
			'$filter'       => $this->t('Filter feeds'),
			'$posts_label'  => $this->t('Posts'),
			'$new_label'    => $this->t('New'),
			'$posts'        => $posts,
			'$servers'      => $servers,
			'$paginate'     => $paginate,
			'$follow'       => $all || $single ? [] : $this->followDialog->getData(FollowTarget::Feed, 'feeds'),
		]);
	}

	/**
	 * Groups the feeds by their server. Servers with a single feed are collected in a common section at the end,
	 * it only gets a heading when there are other sections.
	 *
	 * @param int    $uid      User id
	 * @param array  $contacts Feeds from FeedManager::getList()
	 * @param array  $stats    Statistics from FeedManager::getFeedStats()
	 * @param bool   $single   Only feeds of a single server are shown
	 * @param string $backLink Relative link of the page the feeds are shown on
	 *
	 * @return array
	 * @throws \Exception
	 */
	private function getServers(int $uid, array $contacts, array $stats, bool $single, string $backLink): array
	{
		$threads = $this->feedManager->getLatestPostIds($uid, array_keys($stats));
		$latest  = $this->postPresenter->getPosts($uid, array_values($threads), $backLink);

		$feedHosts = array_map(fn (array $contact): string => parse_url((string) $contact['url'], PHP_URL_HOST) ?: '', $contacts);
		$hosts     = array_count_values($feedHosts);

		$servers = [];
		$others  = [];
		$infos   = $this->groupManager->getServers(array_column($contacts, 'gsid'));
		foreach ($contacts as $key => $contact) {
			$pid  = $contact['pid'];
			$host = $feedHosts[$key];

			$feed = [
				'link'     => $this->feedManager->getLink($contact),
				'name'     => $contact['name'],
				'thumb'    => Contact::getThumb($contact),
				'about'    => Plaintext::shorten(BBCode::toPlaintext($contact['about'], false), 200),
				'posts'    => $stats[$pid]['posts'] ?? 0,
				'new'      => $stats[$pid]['new']   ?? 0,
				'received' => '',
				'latest'   => [],
			];

			$uriId = $threads[$pid] ?? 0;
			if (!empty($latest[$uriId])) {
				$feed['received'] = $latest[$uriId]['timestamp'];
				$feed['latest']   = $latest[$uriId];
			}

			if ($host !== '' && ($single || $hosts[$host] > 1)) {
				$servers[$host] ??= array_merge($this->groupManager->getServerDescription($infos[$contact['gsid']] ?? [], $host), ['feeds' => []]);
				$servers[$host]['feeds'][] = $feed;
			} else {
				$others[] = $feed;
			}
		}

		foreach ($servers as $host => $server) {
			usort($servers[$host]['feeds'], fn ($a, $b): int => strcmp((string) $b['received'], (string) $a['received']));
		}
		usort($servers, fn ($a, $b): int => strcmp((string) $b['feeds'][0]['received'], (string) $a['feeds'][0]['received']));

		if ($others) {
			usort($others, fn ($a, $b): int => strcmp((string) $b['received'], (string) $a['received']));
			$servers[] = ['name' => $servers ? $this->t('Other feeds') : '', 'host' => '', 'info' => '', 'feeds' => $others];
		}

		return $servers;
	}
}
