<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Api\Factory\Mastodon;

use Friendica\Base\BaseFactory;
use Friendica\Delivery\Content\Text\BBCode;
use Friendica\Domain\Contact\Protocol;
use Friendica\Domain\Post\Post;
use Friendica\Base\Network\HTTPException\InternalServerErrorException;
use Friendica\Domain\Post\Media;

class StatusSource extends BaseFactory
{
	/**
	 * @param int $uriId Uri-ID of the item
	 *
	 * @return \Friendica\Delivery\Api\Object\Mastodon\StatusSource
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 * @throws \Exception
	 */
	public function createFromUriId(int $uriId, int $uid): \Friendica\Delivery\Api\Object\Mastodon\StatusSource
	{
		$post = Post::selectOriginal(['uri-id', 'raw-body', 'body', 'title', 'content-warning'], ['uri-id' => $uriId, 'uid' => [0, $uid]]);

		$spoiler_text = $post['title'] ?: $post['content-warning'] ?: BBCode::toPlaintext(BBCode::getAbstract($post['body'], Protocol::ACTIVITYPUB));

		$body = Media::removeFromEndOfBody($post['body']);
		$body = Media::addHTMLLinkToBody($uriId, $body);
		$body = BBCode::setMentionsToAddr($body);
		$body = BBCode::toPlaintext($body);

		return new \Friendica\Delivery\Api\Object\Mastodon\StatusSource($post['uri-id'], $body, $spoiler_text);
	}
}
