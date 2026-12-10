<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Twitter;

use Friendica\Base\BaseFactory;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Tag;
use Psr\Log\LoggerInterface;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;

class Mention extends BaseFactory
{
	public function __construct(LoggerInterface $logger)
	{
		parent::__construct($logger);
	}

	/**
	 * @param int $uriId Uri-ID of the item
	 * @return Array
	 * @throws InternalServerErrorException
	 */
	public function createFromUriId(int $uriId): array
	{
		$mentions = [];
		$tags     = Tag::getByURIId($uriId, [Tag::MENTION, Tag::EXCLUSIVE_MENTION, Tag::IMPLICIT_MENTION]);
		foreach ($tags as $tag) {
			$indices    = [];
			$contact    = Contact::getByURL($tag['url'], false);
			$object     = new \Friendica\Delivery\Api\Object\Twitter\Mention($tag, $contact, $indices);
			$mentions[] = $object->toArray();
		}
		return $mentions;
	}
}
