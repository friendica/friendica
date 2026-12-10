<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon;

use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\App\AppHelper;
use Friendica\Base\L10n\L10n;
use Friendica\Delivery\Api\Factory\Mastodon\Error;
use Friendica\Delivery\Api\Factory\Mastodon\Poll;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\Api\ApiResponse;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Feature\Poll\PollEditing;
use Friendica\Base\Util\Profiler;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Feature\Poll\Question;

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
	 * @throws InternalServerErrorException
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
	 * Like Mastodon, the current counts of a remote poll are fetched in the background when a user requests it
	 */
	private function refreshRemotePoll(int $id, int $uid): void
	{
		$question = Question::getById($id, ['uri-id']);
		if (empty($uid) || empty($question)) {
			return;
		}

		if (Post::exists(['uri-id' => $question['uri-id'], 'uid' => [0, $uid]])) {
			$this->pollEditing->refreshIfOutdated($question['uri-id']);
		}
	}
}
