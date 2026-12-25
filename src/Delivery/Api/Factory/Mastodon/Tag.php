<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\App\BaseURL;
use Friendica\Base\BaseFactory;
use Friendica\Domain\Post\Tag as TagModel;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

class Tag extends BaseFactory
{
	public function __construct(LoggerInterface $logger, private readonly BaseURL $baseUrl)
	{
		parent::__construct($logger);
	}

	/**
	 * @param int $uriId Uri-ID of the item
	 *
	 * @return array
	 * @throws InternalServerErrorException
	 */
	public function createFromUriId(int $uriId): array
	{
		$hashtags = [];
		$tags     = TagModel::getByURIId($uriId, [TagModel::HASHTAG]);
		foreach ($tags as $tag) {
			$hashtag    = new \Friendica\Delivery\Api\Object\Mastodon\Tag($this->baseUrl, $tag);
			$hashtags[] = $hashtag->toArray();
		}
		return $hashtags;
	}
}
