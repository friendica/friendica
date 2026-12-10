<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Domain\Post\Media;

class Card extends BaseFactory
{
	/**
	 * @param int   $uriId   Uri-ID of the item
	 * @param array $history Link request history
	 *
	 * @return \Friendica\Delivery\Api\Object\Mastodon\Card
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 * @throws \Exception
	 */
	public function createFromUriId(int $uriId, array $history = []): \Friendica\Delivery\Api\Object\Mastodon\Card
	{
		$media = Media::getByURIId($uriId, [PostMedia::TYPE_HTML]);
		if (empty($media) || (empty($media[0]['description']) && empty($media[0]['image']) && empty($media[0]['preview']))) {
			return new \Friendica\Delivery\Api\Object\Mastodon\Card([], $history);
		}

		$parts = parse_url((string) $media[0]['url']);
		if (!empty($parts['scheme']) && !empty($parts['host'])) {
			if (empty($media[0]['publisher-name'])) {
				$media[0]['publisher-name'] = $parts['host'];
			}
			if (empty($media[0]['publisher-url']) || empty(parse_url((string) $media[0]['publisher-url'], PHP_URL_SCHEME))) {
				$media[0]['publisher-url'] = $parts['scheme'] . '://' . $parts['host'];

				if (!empty($parts['port'])) {
					$media[0]['publisher-url'] .= ':' . $parts['port'];
				}
			}
		}

		$data = [];

		$data['url']           = $media[0]['url'];
		$data['title']         = $media[0]['name'];
		$data['description']   = $media[0]['description'];
		$data['language']      = $media[0]['language'];
		$data['type']          = 'link';
		$data['author_name']   = $media[0]['author-name'];
		$data['author_url']    = $media[0]['author-url'];
		$data['provider_name'] = $media[0]['publisher-name'];
		$data['provider_url']  = $media[0]['publisher-url'];
		$data['image']         = $media[0]['preview'];
		$data['width']         = $media[0]['preview-width'];
		$data['height']        = $media[0]['preview-height'];
		$data['blurhash']      = $media[0]['blurhash'];
		$data['published']     = $media[0]['published'];

		return new \Friendica\Delivery\Api\Object\Mastodon\Card($data, $history);
	}
}
