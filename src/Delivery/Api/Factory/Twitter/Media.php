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

class Media extends BaseFactory
{
	public function __construct(LoggerInterface $logger)
	{
		parent::__construct($logger);
	}

	/**
	 * @param int $uriId Uri-ID of the attachments
	 * @param string $text
	 *
	 * @return array
	 * @throws InternalServerErrorException
	 */
	public function createFromUriId(int $uriId, string $text): array
	{
		$attachments = [];
		foreach (\Friendica\Domain\Post\Media::getByURIId($uriId, [PostMedia::TYPE_AUDIO, PostMedia::TYPE_IMAGE, PostMedia::TYPE_VIDEO]) as $attachment) {
			if ($attachment['type'] == PostMedia::TYPE_IMAGE) {
				$url = \Friendica\Domain\Post\Media::getUrlForId($attachment['id'], $attachment['url']);
			} elseif (!empty($attachment['preview'])) {
				$url = \Friendica\Domain\Post\Media::getPreviewUrlForId($attachment['id'], $attachment['url']);
			} else {
				$url = $attachment['url'];
			}

			$indices = [];

			$object        = new \Friendica\Delivery\Api\Object\Twitter\Media($attachment, $url, $indices);
			$attachments[] = $object->toArray();
		}

		return $attachments;
	}
}
