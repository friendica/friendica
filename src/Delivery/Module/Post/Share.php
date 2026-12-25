<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Post;

use Friendica\Delivery\Content;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;

/**
 * Generates a share BBCode block for the provided item.
 *
 * Only used in Ajax calls
 */
class Share extends \Friendica\Delivery\Module\BaseModule
{
	public function __construct(private readonly Content\Item $contentItem, private readonly IHandleUserSessions $session, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function rawContent(array $request = [])
	{
		$post_id = $this->parameters['post_id'];
		if (!$post_id || !$this->session->getLocalUserId()) {
			$this->earlyHttpError(403);
		}

		$item = Post::selectFirst(['private', 'body', 'uri', 'plink', 'network'], ['id' => $post_id]);
		if (!$item || $item['private'] == Item::PRIVATE) {
			$this->earlyHttpError(404);
		}

		$shared = $this->contentItem->getSharedPost($item, ['uri']);
		if ($shared && empty($shared['comment'])) {
			$content = '[share]' . $shared['post']['uri'] . '[/share]';
		} elseif (!empty($item['plink']) && !in_array($item['network'], Protocol::FEDERATED)) {
			$content = '[attachment]' . $item['plink'] . '[/attachment]';
		} else {
			$content = '[share]' . $item['uri'] . '[/share]';
		}

		$this->earlyHttpExit($content);
	}
}
