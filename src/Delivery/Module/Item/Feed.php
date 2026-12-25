<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Item;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Response;
use Friendica\Delivery\Protocol\DFRN;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\UnauthorizedException;

/**
 * Controller to display an item (or the whole conversation of an item) as an ATOM Feed
 */
class Feed extends BaseModule
{
	/** @var IManageConfigValues */
	protected $config;
	/** @var IHandleUserSessions */
	protected $session;

	public function __construct(L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, Response $response, IManageConfigValues $config, IHandleUserSessions $session, array $server, array $parameters = [])
	{
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		$this->config  = $config;
		$this->session = $session;
	}

	protected function rawContent(array $request = [])
	{
		if ($this->config->get('system', 'block_public') && !$this->session->isAuthenticated()) {
			throw new UnauthorizedException($this->t('Access denied.'));
		}

		$uriId = $this->parameters['uri-id'];

		$item = Post::selectFirstForUser($this->session->getLocalUserId(), [
			'uri-id',
			'parent-uri-id',
			'author-id',
			'author-link',
			'body',
			'uid',
			'guid',
			'gravity',
		], [
			'uri-id'  => $uriId,
			'private' => [Item::PUBLIC, Item::UNLISTED],
			'uid'     => 0,
		]);

		if (empty($item)) {
			throw new BadRequestException($this->t('Item not found.', ['uri-id' => $uriId]));
		}

		$xml = DFRN::itemFeed($item['uri-id'], $item['uid'], ($this->parameters['mode'] ?? '') === 'conversation');

		if (empty($xml)) {
			throw new InternalServerErrorException($this->t('The feed for this item is unavailable.', ['uri-id' => $uriId]));
		}

		$this->earlyHttpExit($xml, Response::TYPE_ATOM);
	}
}
