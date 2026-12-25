<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Item;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\L10n\L10n;
use Friendica\Domain\Contact\Protocol;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Response;
use Friendica\Domain\Post\Deletion;
use Friendica\Delivery\Protocol\Diaspora;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\ForbiddenException;

/**
 * Performs an activity (like, dislike, announce, attendyes, attendno, attendmaybe)
 * and optionally redirects to a return path
 */
class Activity extends BaseModule
{
	public function __construct(private readonly Deletion $deletion, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, EventDispatcherInterface $eventDispatcher, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function post(array $request = [])
	{
		if (!DI::userSession()->isAuthenticated()) {
			throw new ForbiddenException();
		}

		if (empty($this->parameters['id']) || empty($this->parameters['verb'])) {
			throw new BadRequestException();
		}

		$verb    = $this->parameters['verb'];
		$itemId  = $this->parameters['id'];
		$handled = false;

		if (in_array($verb, ['announce', 'unannounce'])) {
			$item = Post::selectFirst(['network', 'uri-id'], ['id' => $itemId, 'uid' => [DI::userSession()->getLocalUserId(), 0]]);
			if ($item['network'] == Protocol::DIASPORA) {
				$quote = Post::selectFirst(['id'], ['quote-uri-id' => $item['uri-id'], 'body' => '', 'origin' => true, 'uid' => DI::userSession()->getLocalUserId()]);
				if (!empty($quote['id'])) {
					if (!$this->deletion->markForDeletionById($quote['id'])) {
						throw new BadRequestException();
					}
				} else {
					Diaspora::performReshare($item['uri-id'], DI::userSession()->getLocalUserId());
				}
				$handled = true;
			}
		}

		if (!$handled && !Item::performActivity($itemId, $verb, DI::userSession()->getLocalUserId(), null, null, null, null, $request['emoji'] ?? '')) {
			throw new BadRequestException();
		}

		// See if we've been passed a return path to redirect to
		$return_path = $_REQUEST['return'] ?? '';
		if (!empty($return_path)) {
			$rand = '_=' . time();
			if (strpos((string) $return_path, '?')) {
				$rand = "&$rand";
			} else {
				$rand = "?$rand";
			}

			DI::baseUrl()->redirect($return_path . $rand);
		}

		$return = [
			'status'  => 'ok',
			'item_id' => $itemId,
			'verb'    => $verb,
			'state'   => 1,
		];

		// URI ID for refreshing the item's counters in place instead of rebuilding the thread
		$rendered = Post::selectFirst(['uri-id'], ['id' => $itemId, 'uid' => [DI::userSession()->getLocalUserId(), 0]]);
		if (isset($rendered['uri-id'])) {
			$return['uri-id'] = $rendered['uri-id'];
		}

		$this->earlyJsonExit($return);
	}
}
