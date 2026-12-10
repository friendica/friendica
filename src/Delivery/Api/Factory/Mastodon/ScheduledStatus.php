<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Base\Database\Database;
use Friendica\DI;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\ItemURI;
use Friendica\Domain\Media\Photo;
use Friendica\Domain\Post\Post;
use Psr\Log\LoggerInterface;
use Friendica\Feature\Schedule\Delayed;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Base\Network\HTTPException\NotFoundException;

class ScheduledStatus extends BaseFactory
{
	public function __construct(LoggerInterface $logger, private readonly Database $dba)
	{
		parent::__construct($logger);
	}

	/**
	 * @param int $id  Id of the delayed post
	 * @param int $uid Post user
	 *
	 * @return \Friendica\Delivery\Api\Object\Mastodon\ScheduledStatus
	 * @throws InternalServerErrorException
	 */
	public function createFromDelayedPostId(int $id, int $uid): \Friendica\Delivery\Api\Object\Mastodon\ScheduledStatus
	{
		$delayed_post = $this->dba->selectFirst('delayed-post', [], ['id' => $id, 'uid' => $uid]);
		if (empty($delayed_post)) {
			throw new NotFoundException('Scheduled status with ID ' . $id . ' not found for user ' . $uid . '.');
		}

		$parameters = Delayed::getParametersForid($delayed_post['id']);
		if (empty($parameters)) {
			throw new NotFoundException('Scheduled status with ID ' . $id . ' not found for user ' . $uid . '.');
		}

		$media_ids         = [];
		$media_attachments = [];
		foreach ($parameters['attachments'] as $attachment) {
			$id = Photo::getIdForName($attachment['url']);

			$media_ids[]         = (string) $id;
			$media_attachments[] = DI::mstdnAttachment()->createFromPhoto($id);
		}

		$gravity = $parameters['item']['gravity'] ?? Item::GRAVITY_PARENT;

		if (isset($parameters['item']['thr-parent']) && ($gravity != Item::GRAVITY_PARENT)) {
			$in_reply_to_id = ItemURI::getIdByURI($parameters['item']['thr-parent']);
		} else {
			$in_reply_to_id = null;
		}

		return new \Friendica\Delivery\Api\Object\Mastodon\ScheduledStatus($delayed_post, $parameters, $media_ids, $media_attachments, $in_reply_to_id);
	}
}
