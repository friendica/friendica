<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Feature\Channel\Entity\Timeline;
use Friendica\Base\Database\Database;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Psr\Log\LoggerInterface;

class ListEntity extends BaseFactory
{
	public function __construct(LoggerInterface $logger, private readonly Database $dba)
	{
		parent::__construct($logger);
	}

	/**
	 * @throws InternalServerErrorException
	 */
	public function createFromCircleId(int $id): \Friendica\Delivery\Api\Object\Mastodon\ListEntity
	{
		$circle = $this->dba->selectFirst('group', ['name'], ['id' => $id, 'deleted' => false]);
		return new \Friendica\Delivery\Api\Object\Mastodon\ListEntity((string) $id, $circle['name'] ?? '', 'list');
	}

	public function createFromChannel(Timeline $channel): \Friendica\Delivery\Api\Object\Mastodon\ListEntity
	{
		return new \Friendica\Delivery\Api\Object\Mastodon\ListEntity('channel:' . $channel->code, $channel->label, 'followed');
	}

	public function createFromGroup(array $group): \Friendica\Delivery\Api\Object\Mastodon\ListEntity
	{
		return new \Friendica\Delivery\Api\Object\Mastodon\ListEntity('group:' . $group['id'], $group['name'], 'followed');
	}
}
