<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Mastodon;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\Core\L10n;
use Friendica\Factory\Api\Mastodon\Error;
use Friendica\Factory\Api\Mastodon\Poll;
use Friendica\Model\Post;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\BaseApi;
use Friendica\Network\HTTPException;
use Friendica\Post\PollEditing;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * @see https://docs.joinmastodon.org/methods/statuses/polls/
 */
class Polls extends BaseApi
{
	public function __construct(
		private readonly Poll $pollFactory,
		private readonly PollEditing $pollEditing,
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
	) {
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * @throws HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$this->refreshRemotePoll((int) $this->parameters['id'], $uid);

		$this->earlyJsonExit($this->pollFactory->createFromId($this->parameters['id'], $uid));
	}

	/**
	 * Like Mastodon, the current counts of a remote poll are fetched when a user requests it
	 */
	private function refreshRemotePoll(int $id, int $uid): void
	{
		$question = Post\Question::getById($id, ['uri-id']);
		if (empty($uid) || empty($question) || !$this->pollEditing->isOutdated($question['uri-id'])) {
			return;
		}

		$post = Post::selectFirstForUser($uid, ['uri'], ['uri-id' => $question['uri-id'], 'uid' => [0, $uid]]);
		if (!empty($post)) {
			Processor::refreshQuestion($post['uri'], $question['uri-id'], $uid);
		}
	}
}
