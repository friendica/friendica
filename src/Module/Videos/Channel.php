<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Videos;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\App\Page;
use Friendica\BaseModule;
use Friendica\Content\Contact\OwnerLink;
use Friendica\Content\Nav;
use Friendica\Content\Pager;
use Friendica\Content\Video\FetchState;
use Friendica\Content\VideoManager;
use Friendica\Core\L10n;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Core\Theme;
use Friendica\Model\Contact;
use Friendica\Module\Response;
use Friendica\Navigation\SystemMessages;
use Friendica\Network\HTTPException\ForbiddenException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Videos of a single video channel
 */
class Channel extends BaseModule
{
	// Number of videos per page
	private const VIDEOS = 24;

	public function __construct(
		private readonly VideoManager $videoManager,
		private readonly IHandleUserSessions $session,
		private readonly SystemMessages $systemMessages,
		private readonly OwnerLink $ownerLink,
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

		$return = 'videos/channel/' . rawurlencode((string) $this->parameters['id']);

		self::checkFormSecurityTokenRedirectOnError($return, 'videos_channel');

		$contact = $this->getChannel($uid);

		if (!empty($request['fetch'])) {
			if ($this->canFetch($contact, $uid)) {
				$this->videoManager->fetchLatestVideos($contact['id']);
				$this->systemMessages->addInfo($this->t('The latest videos of the channel will be fetched shortly.'));
			}
		} else {
			$this->videoManager->markSeen($uid, $contact['id']);
		}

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

		$contact = $this->getChannel($uid);
		$pcid    = $contact['id'];

		// Without a subscription the public videos of the channel are shown
		$readonly = !$this->videoManager->isSubscribed($uid, $pcid);

		// Channels of followed accounts are subscribed without following the channel itself, so they can't be unfollowed here
		$following = Contact::isSharing($pcid, $uid);

		// After following or unfollowing, the user stays on the page of the channel
		$returnPath = 'videos/channel/' . rawurlencode((string) $this->parameters['id']);

		$stats = $this->videoManager->getChannelStats($uid, [$pcid])[$pcid] ?? ['videos' => 0, 'new' => 0];

		$canFetch   = $this->canFetch($contact, $uid);
		$fetchState = $canFetch ? $this->videoManager->getFetchState($pcid) : FetchState::None;

		$search = trim($request['search'] ?? '');
		$pager  = new Pager($this->l10n, $this->args->getQueryString(), self::VIDEOS);
		$uriIds = $this->videoManager->getVideoIds($uid, [$pcid], $pager->getStart(), $pager->getItemsPerPage(), $search);
		$videos = $this->videoManager->getVideos($uid, $uriIds, $this->videoManager->getLink($contact));

		$tpl = Renderer::getMarkupTemplate('videos/channel.tpl');
		return Renderer::replaceMacros($tpl, [
			'$back'        => $this->t('Back'),
			'$back_link'   => $search !== '' ? 'videos/channel/' . rawurlencode((string) $this->parameters['id']) : ($readonly ? 'videos/discover' : 'videos'),
			'$readonly'    => $readonly,
			'$header'      => $this->videoManager->getHeader($contact, $uid),
			'$subscribe'   => $this->t('Subscribe'),
			'$follow'      => $following ? '' : Contact::getFollowLink((string) $contact['url'], $returnPath),
			'$unfollow'    => $this->ownerLink->getUnfollowButton((string) $contact['url'], $following, $returnPath),
			'$fetch'       => $canFetch ? $this->t('Fetch latest videos') : '',
			'$fetch_state' => match ($fetchState) {
				FetchState::Queued  => $this->t('Fetching of the latest videos is requested'),
				FetchState::Running => $this->t('The latest videos are being fetched'),
				default             => '',
			},
			'$mark_seen'   => $this->t('Mark all as seen'),
			'$form_token'  => self::getFormSecurityToken('videos_channel'),
			'$id'          => rawurlencode((string) $this->parameters['id']),
			'$no_videos'   => $search !== '' ? $this->t('No videos found.') : $this->t('There are no videos in this channel.'),
			'$search'      => $search,
			'$search_desc' => $this->t('Search videos in this channel'),
			'$find'        => $this->t('Find'),
			'$results'     => $search !== '' ? $this->t('Results for: %s', $search) : '',
			'$new_label'   => $this->t('New'),
			'$duration'    => $this->t('Duration'),
			'$views'       => $this->t('Views'),
			'$comments'    => $this->t('Comments'),
			'$likes'       => $this->t('Likes'),
			'$videos'      => $videos,
			'$paginate'    => $search !== '' ? $pager->renderMinimal(count($uriIds)) : $pager->renderFull($stats['videos']),
		]);
	}

	/**
	 * Fetching the outbox is only offered for channels that the user doesn't subscribe to,
	 * since it is done automatically on subscription.
	 *
	 * @param array $contact public contact of the channel
	 * @param int   $uid     User id
	 *
	 * @return bool
	 * @throws \Exception
	 */
	private function canFetch(array $contact, int $uid): bool
	{
		return in_array($contact['network'], [Protocol::ACTIVITYPUB, Protocol::DFRN]) && !$this->videoManager->isSubscribed($uid, $contact['id']);
	}

	/**
	 * The channel can be addressed by the contact id or by its address
	 *
	 * @param int $uid User id
	 *
	 * @return array public contact of the channel
	 * @throws NotFoundException
	 */
	private function getChannel(int $uid): array
	{
		if (is_numeric($this->parameters['id'])) {
			$cid = (int) $this->parameters['id'];
		} else {
			$cid = Contact::getIdForURL($this->parameters['id'], 0, false);
		}

		$pcid = Contact::getPublicContactId($cid, $uid);
		if (!$pcid) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		$contact = Contact::getAccountById($pcid);
		if (empty($contact) || $contact['deleted'] || !$this->videoManager->isChannel($contact)) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		return $contact;
	}
}
