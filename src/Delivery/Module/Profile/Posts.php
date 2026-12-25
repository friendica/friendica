<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Profile;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Http\Page;
use Friendica\Base\App\AppHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\User\Profile as ProfileModel;
use Friendica\Delivery\Module\BaseProfile;
use Friendica\Delivery\Module\Response;
use Friendica\Domain\Post\Repository\PollVote;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;

/**
 * Shows a filtered list of the posts of a profile (media, original posts, reshares, quotes, comments, activities, votes)
 */
class Posts extends BaseProfile
{
	public function __construct(private Page $page, private readonly AppHelper $appHelper, private readonly IHandleUserSessions $session, private readonly IManageConfigValues $config, private readonly PollVote $pollVotes, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function content(array $request = []): string
	{
		$profile = ProfileModel::load($this->appHelper, $this->parameters['nickname']);
		if (empty($profile)) {
			throw new NotFoundException($this->t('User not found.'));
		}

		if ($this->config->get('system', 'block_public') && !$this->session->isAuthenticated()) {
			throw new ForbiddenException($this->t('Access denied.'));
		}

		if (!empty($profile['hidewall']) && !$this->session->isAuthenticated()) {
			$this->baseUrl->redirect('profile/' . $profile['nickname'] . '/restricted');
		}

		if (!$profile['net-publish']) {
			$this->page['htmlhead'] .= '<meta content="noindex, noarchive" name="robots" />' . "\n";
		}

		$cid = Contact::getPublicIdByUserId($profile['uid']);
		if (!$cid) {
			throw new NotFoundException($this->t('User not found.'));
		}

		$uid      = $this->session->getLocalUserId();
		$filter   = $this->parameters['filter'];
		$is_owner = $uid == $profile['uid'];
		$raw      = isset($request['mode']) && ($request['mode'] == 'raw');

		$o = $raw ? '' : self::getTabsHTML($filter, $is_owner, $profile['nickname'], $profile['hide-friends']);

		// Others don't see on which polls a user voted
		if ($filter === 'votes' && !$is_owner) {
			throw new ForbiddenException($this->t('Access denied.'));
		}

		return $o . match ($filter) {
			'activities' => Contact::getActivitiesFromId($cid, $uid, $request),
			'media'      => Contact::getPostsFromId($cid, $uid, true, $request),
			'original'   => Contact::getThreadsFromId($cid, $uid, 0, 0, $request, true),
			'quotes'     => Contact::getQuotesFromId($cid, $uid, $request),
			'reshares'   => Contact::getResharesFromId($cid, $uid, $request),
			'votes'      => Contact::getVotesFromId($cid, $uid, $this->pollVotes, $request),
			default      => Contact::getPostsFromId($cid, $uid, false, $request),
		};
	}
}
