<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Calendar\Event;

use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Post\Event;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Response;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * GET-Controller for event
 * returns the result as JSON
 */
class Get extends \Friendica\Delivery\Module\BaseModule
{
	/** @var IHandleUserSessions */
	protected $session;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IHandleUserSessions $session, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->session = $session;
	}

	protected function rawContent(array $request = [])
	{
		$nickname = $this->parameters['nickname'] ?? $this->session->getLocalUserNickname();
		if (!$nickname) {
			throw new UnauthorizedException();
		}

		$owner = Event::getOwnerForNickname($nickname);

		if (!empty($request['id'])) {
			$events = [Event::getByIdAndUid($owner['uid'], (int) $request['id'])];
		} else {
			$events = Event::getListByDate($owner['uid'], $request['start'] ?? '', $request['end'] ?? '');
		}

		$this->earlyJsonExit($events ? self::map($events) : []);
	}

	private static function map(array $events): array
	{
		return array_map(function ($event) {
			$item = Post::selectFirst(['plink', 'author-name', 'author-avatar', 'author-link', 'private', 'uri-id'], ['id' => $event['itemid']]);
			if (empty($item)) {
				// Using default values when no item had been found
				$item = ['plink' => '', 'author-name' => '', 'author-avatar' => '', 'author-link' => '', 'private' => Item::PUBLIC, 'uri-id' => ($event['uri-id'] ?? 0)];
			}

			return [
				'id'       => $event['id'],
				'title'    => Strings::escapeHtml($event['summary']),
				'start'    => DateTimeFormat::local($event['start']),
				'end'      => DateTimeFormat::local($event['finish']),
				'nofinish' => $event['nofinish'],
				'desc'     => Strings::escapeHtml($event['desc']),
				'location' => Strings::escapeHtml($event['location']),
				'item'     => array_map(Strings::escapeHtml(...), $item),
			];
		}, $events);
	}
}
