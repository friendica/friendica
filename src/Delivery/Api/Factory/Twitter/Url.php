<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Twitter;

use Friendica\Base\BaseFactory;
use Psr\Log\LoggerInterface;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Domain\Post\Media;

class Url extends BaseFactory
{
	public function __construct(LoggerInterface $logger)
	{
		parent::__construct($logger);
	}

	/**
	 * @param int $uriId Uri-ID of the attachments
	 * @return array
	 * @throws InternalServerErrorException
	 */
	public function createFromUriId(int $uriId): array
	{
		$attachments = [];
		foreach (Media::getByURIId($uriId, [PostMedia::TYPE_HTML, PostMedia::TYPE_PLAIN, PostMedia::TYPE_TEXT]) as $attachment) {
			$indices       = [];
			$object        = new \Friendica\Delivery\Api\Object\Twitter\Url($attachment, $indices);
			$attachments[] = $object->toArray();
		}

		return $attachments;
	}
}
