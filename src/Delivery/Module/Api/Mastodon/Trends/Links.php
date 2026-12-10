<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Api\Mastodon\Trends;

use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Module\BaseApi;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Domain\Post\Entity\PostMedia;

/**
 * @see https://docs.joinmastodon.org/methods/trends/#links
 */
class Links extends BaseApi
{
	/**
	 * @throws \Friendica\Base\Network\HTTPException\InternalServerErrorException
	 */
	protected function rawContent(array $request = [])
	{
		$request = $this->getRequest([
			'limit'  => 10, // Maximum number of results to return. Defaults to 10.
			'offset' => 0, // Offset in set, Defaults to 0.
		], $request);

		$condition = ["EXISTS(SELECT `id` FROM `post-media` WHERE `post-media`.`uri-id` = `post-thread-view`.`uri-id` AND `type` = ? AND NOT `name` IS NULL AND NOT `description` IS NULL) AND `private` = ? AND `commented` > ? AND `created` > ?",
			PostMedia::TYPE_HTML, Item::PUBLIC, DateTimeFormat::utc('now -1 day'), DateTimeFormat::utc('now -1 week')];
		$condition = DBA::mergeConditions($condition, ['network' => Protocol::FEDERATED]);

		$trending = [];
		$statuses = Post::selectPostThread(['uri-id', 'total-comments', 'total-actors'], $condition, ['limit' => [$request['offset'], $request['limit']], 'offset' => $request['offset'], 'order' => ['total-actors' => true]]);
		while ($status = Post::fetch($statuses)) {
			$history = [['day' => (string) time(), 'uses' => (string) $status['total-comments'], 'accounts' => (string) $status['total-actors']]];
			$link    = DI::mstdnCard()->createFromUriId($status['uri-id'], $history)->toArray();
			if ($link) {
				$trending[] = $link;
			}
		}
		DBA::close($statuses);

		if (!empty($trending)) {
			$this->setPaginationLinkHeaderByOffsetLimit($request['offset'], $request['limit']);
		}

		$this->earlyJsonExit($trending);
	}
}
