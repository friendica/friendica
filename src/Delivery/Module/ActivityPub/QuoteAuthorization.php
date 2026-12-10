<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\ActivityPub;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Domain\Post\Quote;

/**
 * ActivityPub QuoteAuthorization
 */
class QuoteAuthorization extends BaseModule
{
	protected function rawContent(array $request = [])
	{
		if (empty($this->parameters['guid'])) {
			throw new BadRequestException();
		}

		if (empty($this->parameters['remote'])) {
			throw new BadRequestException();
		}

		$local = Post::selectFirst(['uri-id', 'uri', 'author-link'], ['guid' => $this->parameters['guid'], 'origin' => true, 'private' => [Item::PUBLIC, Item::UNLISTED]]);
		if (!isset($local['uri'])) {
			$this->logger->info('Quoted post not found or not public', ['guid' => $this->parameters['guid'], 'remote' => $this->parameters['remote']]);
			throw new NotFoundException();
		}

		$remote = Post::selectFirstPost(['uri-id', 'uri'], ['guid' => $this->parameters['remote']]);
		if (!isset($remote['uri'])) {
			$this->logger->info('Quoting post not found', ['guid' => $this->parameters['guid'], 'remote' => $this->parameters['remote']]);
			throw new NotFoundException();
		}

		if (!Quote::isQuoting($remote['uri-id'], $local['uri-id'])) {
			$this->logger->info('Post does not quote the quoted post', ['quote' => $local['uri'], 'remote' => $remote['uri']]);
			throw new NotFoundException();
		}

		$data = [
			'@context'          => ActivityPub::CONTEXT,
			'type'              => 'QuoteAuthorization',
			'id'                => $local['uri'] . '/quote_authorization/' . $this->parameters['remote'],
			'attributedTo'      => $local['author-link'],
			'interactingObject' => $remote['uri'],
			'interactionTarget' => $local['uri'],
		];

		// Relaxed CORS header for public items
		header('Access-Control-Allow-Origin: *');
		$this->earlyJsonExit($data, 'application/activity+json');
	}
}
