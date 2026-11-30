<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Module\Item;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\BaseModule;
use Friendica\Content\Post\PollRenderer;
use Friendica\Core\L10n;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use Friendica\Model\Post;
use Friendica\Module\Response;
use Friendica\Network\HTTPException;
use Friendica\Post\Exception\InvalidVoteException;
use Friendica\Post\Exception\PollNotFoundException;
use Friendica\Post\PollVoting;
use Friendica\Security\FormSecurityToken;
use Friendica\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * Vote on a poll
 */
class Vote extends BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
		private readonly FormSecurityToken $formSecurityToken,
		private readonly PollVoting $pollVoting,
		private readonly PollRenderer $pollRenderer,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters, $eventDispatcher);
	}

	protected function post(array $request = []): void
	{
		if (!$this->session->isAuthenticated()) {
			throw new HTTPException\ForbiddenException($this->t('Access denied.'));
		}

		if (!$this->formSecurityToken->isRequestValid($request, $this->server, PollVoting::FORM_TOKEN)) {
			throw new HTTPException\ForbiddenException($this->formSecurityToken->getErrorMessage());
		}

		$uid  = $this->session->getLocalUserId();
		$item = Post::selectFirstForUser($uid, ['id', 'uri-id'], ['uid' => [0, $uid], 'id' => $this->parameters['id'] ?? 0]);
		if (empty($item)) {
			throw new HTTPException\NotFoundException();
		}

		try {
			$this->pollVoting->vote($item['uri-id'], $uid, (array) ($request['choices'] ?? []));
		} catch (PollNotFoundException $e) {
			throw new HTTPException\NotFoundException($e->getMessage(), $e);
		} catch (InvalidVoteException $e) {
			throw new HTTPException\UnprocessableEntityException($e->getMessage(), $e);
		}

		// The current counts, so the results are visible right after the vote
		$item = Post::selectFirstForUser($uid, ['id', 'uri-id', 'question-id', 'question-multiple', 'question-voters', 'question-end-time'], ['id' => $item['id']]);

		$this->earlyJsonExit(['status' => 'ok', 'html' => $this->pollRenderer->render($item ?: [], $uid)]);
	}
}
