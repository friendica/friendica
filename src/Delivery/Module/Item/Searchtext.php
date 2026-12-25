<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Item;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\App\BaseURL;
use Friendica\Feature\Channel\Engagement;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;

/**
 * Return the search text of a given item id
 */
class Searchtext extends BaseModule
{
	public function __construct(private readonly IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		if (!$this->session->isAuthenticated()) {
			throw new ForbiddenException($this->l10n->t('Access denied.'));
		}

		if (empty($this->parameters['id'])) {
			throw new BadRequestException();
		}

		$item = Post::selectFirstForUser($this->session->getLocalUserId(), ['uri-id'], ['uid' => [0, $this->session->getLocalUserId()], 'uri-id' => $this->parameters['id']]);
		if (empty($item)) {
			throw new NotFoundException();
		}

		$search = DBA::selectFirst('post-searchindex', [], ['uri-id' => $item['uri-id']]);
		if (empty($search)) {
			$this->earlyHttpExit($this->l10n->t('No search text found for this item. This can happen when the author has set their account to be non-discoverable or their posts to be non-indexable for searches.'));
		}

		$this->earlyHttpExit(Engagement::unescapeKeywords($search['searchtext']));
	}
}
