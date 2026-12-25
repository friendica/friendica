<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Feeds;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Contact\OwnerLink;
use Friendica\Delivery\Content\Feed\FeedManager;
use Friendica\Delivery\Content\Feed\PostPresenter;
use Friendica\Delivery\Content\Nav;
use Friendica\Delivery\Content\Pager;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Render\Renderer;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * Posts of a single feed
 */
class Feed extends BaseModule
{
	// Number of posts per page
	private const POSTS = 20;

	public function __construct(
		private readonly FeedManager $feedManager,
		private readonly PostPresenter $postPresenter,
		private readonly IHandleUserSessions $session,
		private readonly OwnerLink $ownerLink,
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

		$feed   = $this->getFeed($uid);
		$return = $this->feedManager->getLink($feed);

		self::checkFormSecurityTokenRedirectOnError($return, 'feeds_feed');

		$this->feedManager->markSeen($uid, $feed['pid']);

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

		$feed  = $this->getFeed($uid);
		$stats = $this->feedManager->getFeedStats($uid, [$feed['pid']])[$feed['pid']] ?? ['posts' => 0, 'new' => 0];

		$pager  = new Pager($this->l10n, $this->args->getQueryString(), self::POSTS);
		$uriIds = $this->feedManager->getPostIds($uid, [$feed['pid']], $pager->getStart(), $pager->getItemsPerPage());

		$unfollow = $this->ownerLink->getUnfollowButton((string) $feed['url'], true, 'feeds');

		$tpl = Renderer::getMarkupTemplate('feeds/feed.tpl');
		return Renderer::replaceMacros($tpl, [
			'$header'     => $this->postPresenter->getHeader($feed, $stats),
			'$action'     => $this->feedManager->getLink($feed),
			'$back'       => $this->t('Back'),
			'$unfollow'   => $unfollow,
			'$mark_seen'  => $this->t('Mark all as seen'),
			'$form_token' => self::getFormSecurityToken('feeds_feed'),
			'$no_posts'   => $this->t('There are no posts yet.'),
			'$posts'      => $this->postPresenter->getPosts($uid, $uriIds, $this->feedManager->getLink($feed)),
			'$paginate'   => $pager->renderFull($stats['posts']),
		]);
	}

	/**
	 * Only feeds that the user is subscribed to are shown
	 *
	 * @param int $uid User id
	 *
	 * @return array Feed from FeedManager::getList()
	 * @throws NotFoundException
	 */
	private function getFeed(int $uid): array
	{
		$feed = $this->feedManager->getFeed($uid, (int) $this->parameters['id']);
		if (empty($feed)) {
			throw new NotFoundException($this->t('Contact not found.'));
		}

		return $feed;
	}
}
