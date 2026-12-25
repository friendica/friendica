<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\ActivityPub;

use Friendica\Delivery\Module\BaseModule;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Base\Activity\Activity;
use Friendica\Delivery\Protocol\ActivityPub;
use Friendica\Base\Util\EmojiReaction;
use Friendica\Base\Util\HTTPSignature;
use Friendica\Base\Util\Network;
use Friendica\Base\Util\Strings;
use Friendica\Base\Network\HTTPException\BadRequestException;
use Friendica\Base\Network\HTTPException\NotFoundException;
use Friendica\Delivery\Protocol\ActivityPub\Transmitter;

/**
 * ActivityPub Objects
 */
class Objects extends BaseModule
{
	protected function rawContent(array $request = [])
	{
		if (empty($this->parameters['guid'])) {
			throw new BadRequestException();
		}

		if (!ActivityPub::isRequest()) {
			DI::baseUrl()->redirect(str_replace('objects/', 'display/', DI::args()->getQueryString()));
		}

		$itemuri = DBA::selectFirst('item-uri', ['id'], ['guid' => $this->parameters['guid']]);

		if (DBA::isResult($itemuri)) {
			$this->logger->info('Provided GUID found.', ['guid' => $this->parameters['guid'], 'uri-id' => $itemuri['id']]);
		} else {
			// The item URI does not always contain the GUID. This means that we have to search the URL instead
			$url     = DI::baseUrl() . '/' . DI::args()->getQueryString();
			$nurl    = Strings::normaliseLink($url);
			$ssl_url = str_replace('http://', 'https://', $nurl);

			$itemuri = DBA::selectFirst('item-uri', ['guid', 'id'], ['uri' => [$url, $nurl, $ssl_url]]);
			if (DBA::isResult($itemuri)) {
				$this->logger->info('URL found.', ['url' => $url, 'guid' => $itemuri['guid'], 'uri-id' => $itemuri['id']]);
			} else {
				$this->logger->info('URL not found.', ['url' => $url]);
				throw new NotFoundException();
			}
		}

		$item = Post::selectFirst([], ['uri-id' => $itemuri['id'], 'origin' => true]);
		if (!DBA::isResult($item)) {
			throw new NotFoundException();
		}

		$validated = in_array($item['private'], [Item::PUBLIC, Item::UNLISTED]);

		if (!$validated) {
			$requester = HTTPSignature::getSigner('', $_SERVER);
			if (!empty($requester)) {
				$receivers   = Item::enumeratePermissions($item, false);
				$receivers[] = $item['contact-id'];

				$validated = in_array(Contact::getIdForURL($requester, $item['uid']), $receivers);
				if (!$validated) {
					// An unknown signer can't be a receiver, probing it would only call back the remote system.
					$validated = in_array(Contact::getIdForURL($requester, 0, false), $receivers);
				}
			}
		}

		if (!$validated) {
			throw new NotFoundException();
		}

		$etag          = md5($this->parameters['guid'] . '-' . $item['changed']);
		$last_modified = $item['changed'];
		Network::checkEtagModified($etag, $last_modified);

		if (($this->parameters['activity'] ?? '') === 'replies') {
			$posts         = Post::toArray(Post::selectPosts(['uri'], ['thr-parent-id' => $item['uri-id'], 'gravity' => Item::GRAVITY_COMMENT, 'deleted' => false, 'private' => [Item::PUBLIC, Item::UNLISTED]]));
			$data          = ['@context' => ActivityPub::CONTEXT];
			$data['id']    = DI::baseUrl() . '/' . DI::args()->getQueryString();
			$data['type']  = 'OrderedCollection';
			$data['items'] = array_column($posts, 'uri');
		} elseif (($this->parameters['activity'] ?? '') === 'reactions') {
			$posts         = Post::toArray(Post::selectPosts(['uri', 'body'], ['thr-parent-id' => $item['uri-id'], 'gravity' => Item::GRAVITY_ACTIVITY, 'verb' => [Activity::LIKE, Activity::EMOJIREACT], 'deleted' => false, 'private' => [Item::PUBLIC, Item::UNLISTED]]));
			$posts         = array_filter($posts, fn ($post): bool => EmojiReaction::isReaction((string) $post['body']));
			$data          = ['@context' => ActivityPub::CONTEXT];
			$data['id']    = DI::baseUrl() . '/' . DI::args()->getQueryString();
			$data['type']  = 'OrderedCollection';
			$data['items'] = array_values(array_column($posts, 'uri'));
		} elseif (!isset($this->parameters['activity']) && ($item['gravity'] !== Item::GRAVITY_ACTIVITY)) {
			$activity = Transmitter::createCachedActivityFromItem($item['id'], false, true);
			if (empty($activity['type'])) {
				throw new NotFoundException();
			}

			$activity['type'] = $activity['type'] == 'Update' ? 'Create' : $activity['type'];

			// Only display "Create" activity objects here, no reshares or anything else
			if (empty($activity['object']) || ($activity['type'] != 'Create')) {
				throw new NotFoundException();
			}

			$data = ['@context' => ActivityPub::CONTEXT];
			$data = array_merge($data, $activity['object']);
		} elseif (empty($this->parameters['activity']) || in_array(
			$this->parameters['activity'],
			['Create', 'Announce', 'Update', 'Like', 'Dislike', 'Accept', 'Reject',
				'TentativeAccept', 'Follow', 'Add', 'Delete'],
		)) {
			$data = Transmitter::createCachedActivityFromItem($item['id']);
			if (empty($data)) {
				throw new NotFoundException();
			}
			if (!empty($this->parameters['activity']) && ($this->parameters['activity'] != 'Create')) {
				$data['type'] = $this->parameters['activity'];
				$data['id']   = str_replace('/Create', '/' . $this->parameters['activity'], $data['id']);
			}
		} else {
			throw new NotFoundException();
		}

		// Relaxed CORS header for public items
		header('Access-Control-Allow-Origin: *');

		if ($item['deleted']) {
			$this->earlyJsonError(410, $data, 'application/activity+json');
		} else {
			$this->earlyJsonExit($data, 'application/activity+json');
		}
	}
}
