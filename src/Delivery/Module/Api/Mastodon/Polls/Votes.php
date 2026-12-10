<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Module\Api\Mastodon\Polls;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Base\L10n\L10n;
use Friendica\Delivery\Api\Factory\Mastodon\Error;
use Friendica\Delivery\Api\Factory\Mastodon\Poll;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Domain\Post\Exception\InvalidVoteException;
use Friendica\Domain\Post\Exception\PollNotFoundException;
use Friendica\Feature\Poll\PollVoting;
use Friendica\Base\Util\Profiler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Feature\Poll\Question;

/**
 * @see https://docs.joinmastodon.org/methods/polls/#vote
 */
class Votes extends BaseApi
{
	public function __construct(
		private readonly Poll $pollFactory,
		private readonly PollVoting $pollVoting,
		Error $errorFactory,
		AppHelper $appHelper,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		ApiResponse $response,
		array $server,
		array $parameters,
		EventDispatcherInterface $eventDispatcher,
	) {
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);

		// BaseApi doesn't pass the dispatcher on to BaseModule
		$this->setEventDispatcher($eventDispatcher);
	}

	/**
	 * @throws InternalServerErrorException
	 */
	protected function post(array $request = []): void
	{
		$this->checkAllowedScope(self::SCOPE_WRITE);
		$uid = self::getCurrentUserID();

		$request = $this->getRequest([
			'choices' => [], // Array of own votes containing index for each option (starting from 0)
		], $request);

		$question = Question::getById($this->parameters['id'] ?? 0, ['uri-id']);
		if (empty($question)) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		try {
			$this->pollVoting->vote($question['uri-id'], $uid, (array) $request['choices']);
		} catch (PollNotFoundException) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		} catch (InvalidVoteException $e) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity($e->getMessage()));
		}

		$this->earlyJsonExit($this->pollFactory->createFromId((int) $this->parameters['id'], $uid)->toArray());
	}
}
