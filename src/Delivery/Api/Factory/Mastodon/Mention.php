<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\App\BaseURL;
use Friendica\Base\BaseFactory;
use Friendica\Delivery\Api\Collection\Mastodon\Mentions;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Tag;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

class Mention extends BaseFactory
{
	public function __construct(LoggerInterface $logger, private readonly BaseURL $baseUrl)
	{
		parent::__construct($logger);
	}

	/**
	 * @param int $uriId Uri-ID of the item
	 * @return Mentions
	 * @throws InternalServerErrorException
	 */
	public function createFromUriId(int $uriId): Mentions
	{
		$mentions = new Mentions();
		$tags     = Tag::getByURIId($uriId, [Tag::MENTION, Tag::EXCLUSIVE_MENTION, Tag::IMPLICIT_MENTION]);
		foreach ($tags as $tag) {
			$contact    = Contact::getByURL($tag['url'], false);
			$mentions[] = new \Friendica\Delivery\Api\Object\Mastodon\Mention($this->baseUrl, $tag, $contact);
		}
		return $mentions;
	}
}
