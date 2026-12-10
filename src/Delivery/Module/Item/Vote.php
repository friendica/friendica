<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Item;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Delivery\Module\BaseModule;
use Friendica\Delivery\Content\Post\PollRenderer;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Response;
use Friendica\Domain\Post\Exception\InvalidVoteException;
use Friendica\Domain\Post\Exception\PollNotFoundException;
use Friendica\Feature\Poll\PollVoting;
use Friendica\Base\Session\FormSecurityToken;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\ForbiddenException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Base\Network\HTTPException\UnprocessableEntityException;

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
			throw new ForbiddenException($this->t('Access denied.'));
		}

		if (!$this->formSecurityToken->isRequestValid($request, $this->server, PollVoting::FORM_TOKEN)) {
			throw new ForbiddenException($this->formSecurityToken->getErrorMessage());
		}

		$uid  = $this->session->getLocalUserId();
		$item = Post::selectFirstForUser($uid, ['id', 'uri-id'], ['uid' => [0, $uid], 'id' => $this->parameters['id'] ?? 0]);
		if (empty($item)) {
			throw new NotFoundException();
		}

		try {
			$this->pollVoting->vote($item['uri-id'], $uid, (array) ($request['choices'] ?? []));
		} catch (PollNotFoundException $e) {
			throw new NotFoundException($e->getMessage(), $e);
		} catch (InvalidVoteException $e) {
			throw new UnprocessableEntityException($e->getMessage(), $e);
		}

		// The current counts, so the results are visible right after the vote
		$item = Post::selectFirstForUser($uid, ['id', 'uri-id', 'question-id', 'question-multiple', 'question-voters', 'question-end-time'], ['id' => $item['id']]);

		$this->earlyJsonExit(['status' => 'ok', 'html' => $this->pollRenderer->render($item ?: [], $uid)]);
	}
}
