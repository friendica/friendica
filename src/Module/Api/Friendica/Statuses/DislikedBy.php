<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Module\Api\Friendica\Statuses;

use Friendica\App\Arguments;
use Friendica\App\BaseURL;
use Friendica\AppHelper;
use Friendica\Content\Conversation\PostInteractions;
use Friendica\Core\L10n;
use Friendica\DI;
use Friendica\Factory\Api\Mastodon\Error;
use Friendica\Model\Post;
use Friendica\Module\Api\ApiResponse;
use Friendica\Module\BaseApi;
use Friendica\Util\Profiler;
use Psr\Log\LoggerInterface;

/**
 * @see https://docs.joinmastodon.org/methods/statuses/
 */
class DislikedBy extends BaseApi
{
	public function __construct(private readonly PostInteractions $postInteractions, Error $errorFactory, AppHelper $appHelper, L10n $l10n, BaseURL $baseUrl, Arguments $args, LoggerInterface $logger, Profiler $profiler, ApiResponse $response, array $server, array $parameters = [])
	{
		parent::__construct($errorFactory, $appHelper, $l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	/**
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$uid = self::getCurrentUserID();

		if (empty($this->parameters['id'])) {
			$this->logAndJsonError(422, $this->errorFactory->UnprocessableEntity());
		}

		$id = $this->parameters['id'];
		if (!Post::exists(Post::excludePrivateCopies(['uri-id' => $id, 'uid' => [0, $uid]]))) {
			$this->logAndJsonError(404, $this->errorFactory->RecordNotFound());
		}

		// The actors are selected like in the interaction lists of the web interface, so that visibility and blocked contacts are handled in the same way
		$actors = $this->postInteractions->getActorIds(PostInteractions::DISLIKES, (int) $id, $uid, 0, 80);

		$accounts = [];

		foreach (array_keys($actors) as $authorId) {
			$accounts[] = DI::mstdnAccount()->createFromContactId($authorId, $uid);
		}

		$this->earlyJsonExit($accounts);
	}
}
