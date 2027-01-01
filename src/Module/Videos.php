<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Page;
use Friendica\BaseModule;
use Friendica\Content\Contact\FollowDialog;
use Friendica\Content\Contact\FollowTarget;
use Friendica\Content\GroupManager;
use Friendica\Content\Nav;
use Friendica\Content\Pager;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\Plaintext;
use Friendica\Content\VideoManager;
use Friendica\Core\L10n;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Core\Theme;
use Friendica\Model\Contact;
use Friendica\Model\GServer;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Overview of the newest videos and of the video channels the user is subscribed to
 */
class Videos extends BaseModule
{
	// Number of videos in the preview of the newest videos
	private const LATEST = 12;

	public function __construct(
		private readonly VideoManager $videoManager,
		private readonly GroupManager $groupManager,
		private readonly FollowDialog $followDialog,
		private readonly IHandleUserSessions $session,
		private readonly Page $page,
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
		$return = 'videos' . ($host !== '' ? '/' . rawurlencode($host) : '');

		self::checkFormSecurityTokenRedirectOnError($return, 'videos');

		$this->videoManager->markAllSeen($uid, $host);

		$this->baseUrl->redirect($return);
	}

	protected function content(array $request = []): string
	{
		$uid = $this->session->getLocalUserId();
		if (!$uid) {
			throw new ForbiddenException($this->t('Permission denied.'));
		}

		Nav::setSelected('videos');
		$this->page->registerFooterScript(Theme::getPathForFile('js/module/videos/videos.js'));
		$this->followDialog->registerAssets();

		$filterHost = (string) ($this->parameters['host'] ?? '');
		$contacts   = $this->videoManager->getListByHost($uid, $filterHost);
		if ($filterHost !== '' && empty($contacts)) {
			throw new NotFoundException($this->t('Server not found.'));
		}

		$backLink = 'videos' . ($filterHost !== '' ? '/' . rawurlencode($filterHost) : '');
		$pcids    = array_column($contacts, 'pid');
		$stats    = $this->videoManager->getChannelStats($uid, $pcids);

		// Directly subscribed channels and the channels of followed accounts are mixed, so they are sorted by their newest video
		usort($contacts, fn (array $a, array $b): int => strcmp($stats[$b['pid']]['latest'] ?? '', $stats[$a['pid']]['latest'] ?? ''));

		$search   = trim($request['search'] ?? '');
		$all      = !empty($request['all']);
		$paginate = '';
		if ($search !== '') {
			$pager    = new Pager($this->l10n, $this->args->getQueryString(), self::LATEST * 2);
			$uriIds   = $this->videoManager->getVideoIds($uid, $pcids, $pager->getStart(), $pager->getItemsPerPage(), $search);
			$paginate = $pager->renderMinimal(count($uriIds));
		} elseif ($all) {
			$pager    = new Pager($this->l10n, $this->args->getQueryString(), self::LATEST * 2);
			$uriIds   = $this->videoManager->getVideoIds($uid, $pcids, $pager->getStart(), $pager->getItemsPerPage());
			$paginate = $pager->renderFull(array_sum(array_column($stats, 'videos')));
		} else {
			$uriIds = $this->videoManager->getUnseenVideoIds($uid, $pcids, self::LATEST);
		}

		$videos = $this->videoManager->getVideos($uid, $uriIds, $backLink);

		$channels = [];
		$servers  = $this->groupManager->getServers(array_column($contacts, 'gsid'));
		if (!$all && $search === '') {
			$latestIds = $this->videoManager->getLatestVideos($uid, array_keys($stats));
			$latest    = array_column($this->videoManager->getVideos($uid, array_values($latestIds), $backLink), null, 'id');

			// The channels are already sorted by their newest video, so the servers are sorted by the newest video of their channels as well
			foreach ($contacts as $contact) {
				$pid  = $contact['pid'];
				$host = parse_url((string) $contact['url'], PHP_URL_HOST) ?: '';

				$channels[$host] ??= array_merge($this->groupManager->getServerDescription($servers[$contact['gsid']] ?? [], $host), [
					'gsid'     => $contact['gsid'],
					'channels' => [],
				]);
				$channels[$host]['channels'][] = [
					'link'    => $this->videoManager->getLink($contact),
					'profile' => Contact::magicLinkByContact($contact),
					'name'    => $contact['name'],
					'thumb'   => Contact::getThumb($contact),
					'about'   => Plaintext::shorten(BBCode::toPlaintext($contact['about'], false), 200),
					'videos'  => $stats[$pid]['videos']         ?? 0,
					'new'     => $stats[$pid]['new']            ?? 0,
					'latest'  => $latest[$latestIds[$pid] ?? 0] ?? [],
				];
			}
		}

		if ($filterHost !== '') {
			$contact = reset($contacts);
			$single  = $this->groupManager->getServerDescription($servers[$contact['gsid']] ?? [], parse_url((string) $contact['url'], PHP_URL_HOST) ?: $filterHost);

			$single['gsid'] = $contact['gsid'];

			// Channels can only be discovered on video platforms, not on servers that only provide feeds like podcasts or YouTube
			$discoverLink = in_array($servers[$contact['gsid']]['platform'] ?? '', GServer::VIDEO_PLATFORMS, true) ? 'videos/discover/' . $contact['gsid'] : '';
		} else {
			$single       = [];
			$discoverLink = 'videos/discover';
		}

		if ($search !== '') {
			$title = $this->t('Results for: %s', $search);
		} elseif ($single) {
			$title = $all ? $this->t('Newest videos on %s', $single['name']) : $single['name'];
		} else {
			$title = $all ? $this->t('Newest videos') : $this->t('Videos');
		}

		$tpl = Renderer::getMarkupTemplate('videos.tpl');
		return Renderer::replaceMacros($tpl, [
			'$title'          => $title,
			'$single'         => $single,
			'$all'            => $all,
			'$list'           => $all || $search !== '',
			'$search'         => $search,
			'$search_desc'    => $single ? $this->t('Search videos on %s', $single['name']) : $this->t('Search videos'),
			'$find'           => $this->t('Find'),
			'$action'         => $backLink,
			'$discover_link'  => $discoverLink,
			'$latest_title'   => $this->t('New videos'),
			'$show_all'       => array_sum(array_column($stats, 'videos')) > 0 ? $this->t('Show all') : '',
			'$channels_title' => $this->t('Channels'),
			'$discover'       => $this->t('Discover channels'),
			'$back'           => $this->t('Back'),
			'$mark_seen'      => $this->t('Mark all as seen'),
			'$form_token'     => self::getFormSecurityToken('videos'),
			'$no_channels'    => $this->t('You are not subscribed to any video channels.'),
			'$no_videos'      => $search !== '' ? $this->t('No videos found.') : $this->t('There are no videos yet.'),
			'$no_unseen'      => $this->t('There are no new videos.'),
			'$no_latest'      => $this->t('No videos yet'),
			'$filter'         => $this->t('Filter channels'),
			'$videos_label'   => $this->t('Videos'),
			'$new_label'      => $this->t('New'),
			'$duration'       => $this->t('Duration'),
			'$views'          => $this->t('Views'),
			'$comments'       => $this->t('Comments'),
			'$likes'          => $this->t('Likes'),
			'$videos'         => $videos,
			'$channels'       => $channels,
			'$paginate'       => $paginate,
			'$follow'         => $single || $all || $search !== '' ? [] : $this->followDialog->getData(FollowTarget::Video, 'videos'),
		]);
	}
}
