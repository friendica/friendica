<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Module\Post\Tag;

use Friendica\Base\Cache\Capability\ICanCache;
use Friendica\Base\L10n\L10n;
use Friendica\Base\Session\Capability\IHandleUserSessions;
use Friendica\Base\System\System;
use Friendica\Base\Queue\Worker;
use Friendica\Base\Event\InsertPostLocalEndEvent;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Delivery\Module\Response;
use Friendica\Domain\Post\UriGenerator;
use Friendica\Base\Activity\Activity;
use Friendica\Delivery\Protocol\Delivery;
use Friendica\Base\Util\Profiler;
use Friendica\Base\Util\XML;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Base\App\Arguments;
use Friendica\Base\App\BaseURL;
use Friendica\Base\Activity\ObjectType;

/**
 * Asynchronous post tagging endpoint. Only used in Ajax calls.
 */
class Add extends \Friendica\Delivery\Module\BaseModule
{
	public function __construct(
		private readonly IHandleUserSessions $session,
		private readonly EventDispatcherInterface $eventDispatcher,
		private readonly UriGenerator $postUriGenerator,
		private readonly ICanCache $cache,
		L10n $l10n,
		BaseURL $baseUrl,
		Arguments $args,
		LoggerInterface $logger,
		Profiler $profiler,
		Response $response,
		array $server,
		array $parameters = [],
	) {
		parent::__construct($l10n, $baseUrl, $args, $logger, $profiler, $response, $server, $parameters);
	}

	protected function post(array $request = [])
	{
		if (!$this->session->isAuthenticated()) {
			return;
		}

		$term = trim($request['term'] ?? '');
		// no commas allowed
		$term = str_replace([',', ' ', '<', '>'], ['', '_', '', ''], $term);

		if (!$term) {
			return;
		}

		$item_id = $this->parameters['item_id'];

		$this->logger->debug('Tag', ['term' => $term, 'item_id' => $item_id]);

		$item = Post::selectFirst([], ['id' => $item_id]);
		if (!$item) {
			$this->logger->info('Item not found', ['item_id' => $item_id]);
			return;
		}

		$owner_uid = $item['uid'];
		if ($this->session->getLocalUserId() != $owner_uid) {
			return;
		}

		$contact = Contact::selectFirst([], ['self' => true, 'uid' => $this->session->getLocalUserId()]);
		if (!$contact) {
			$this->logger->warning('Self contact not found.', ['uid' => $this->session->getLocalUserId()]);
			return;
		}

		$targettype = $item['resource-id'] ? ObjectType::IMAGE : ObjectType::NOTE;
		$link       = XML::escape('<link rel="alternate" type="text/html" href="' . $this->baseUrl . '/display/' . $item['guid'] . '" />' . "\n");
		$body       = XML::escape($item['body']);

		$target = <<< EOT
	<target>
		<type>$targettype</type>
		<local>1</local>
		<id>{$item['uri']}</id>
		<link>$link</link>
		<title></title>
		<content>$body</content>
	</target>
EOT;

		$objtype = ObjectType::TAGTERM;
		$tagid   = $this->baseUrl . '/search?tag=' . urlencode($term);
		$xterm   = XML::escape($term);

		$obj = <<< EOT
	<object>
		<type>$objtype</type>
		<local>1</local>
		<id>$tagid</id>
		<link>$tagid</link>
		<title>$xterm</title>
		<content>$xterm</content>
	</object>
EOT;

		$tagger_link = '[url=' . $contact['url'] . ']' . $contact['name'] . '[/url]';
		$author_link = '[url=' . $item['author-link'] . ']' . $item['author-name'] . '[/url]';
		$post_link   = '[url=' . $item['plink'] . ']' . ($item['resource-id'] ? $this->t('photo') : $this->t('post')) . '[/url]';
		$term_link   = '#[url=' . $tagid . ']' . $term . '[/url]';

		$post = [
			'guid'          => System::createUUID(),
			'uri'           => $this->postUriGenerator->newURI(),
			'uid'           => $owner_uid,
			'contact-id'    => $contact['id'],
			'wall'          => $item['wall'],
			'gravity'       => Item::GRAVITY_COMMENT,
			'parent'        => $item['id'],
			'thr-parent'    => $item['uri'],
			'owner-name'    => $item['author-name'],
			'owner-link'    => $item['author-link'],
			'owner-avatar'  => $item['author-avatar'],
			'author-name'   => $contact['name'],
			'author-link'   => $contact['url'],
			'author-avatar' => $contact['thumb'],
			'body'          => $this->t('%1$s tagged %2$s\'s %3$s with %4$s', $tagger_link, $author_link, $post_link, $term_link),
			'verb'          => Activity::TAG,
			'target-type'   => $targettype,
			'target'        => $target,
			'object-type'   => $objtype,
			'object'        => $obj,
			'private'       => $item['private'],
			'allow_cid'     => $item['allow_cid'],
			'allow_gid'     => $item['allow_gid'],
			'deny_cid'      => $item['deny_cid'],
			'deny_gid'      => $item['deny_gid'],
			'visible'       => 1,
			'unseen'        => 1,
			'origin'        => 1,
		];

		$post_id = Item::insert($post);

		if (!$item['visible']) {
			Item::update(['visible' => true], ['id' => $item['id']]);
		}

		Tag::store($item['uri-id'], Tag::HASHTAG, $term);

		if ($item['origin'] && $item['wall']) {
			$this->cache->delete(Tag::TAG_CLOUD_CACHE_KEY . $owner_uid);
		}

		$post['id'] = $post_id;

		$event = $this->eventDispatcher->dispatch(
			new InsertPostLocalEndEvent($post),
		);

		$post = $event->getItemArray();

		$post = Post::selectFirst(['uri-id', 'uid'], ['id' => $post_id]);

		Worker::add(Worker::PRIORITY_HIGH, 'Notifier', Delivery::POST, $post['uri-id'], $post['uid']);
		System::exit();
	}
}
