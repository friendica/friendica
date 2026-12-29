<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Factory\Api\Mastodon;

use Friendica\BaseFactory;
use Friendica\Content\ContactSelector;
use Friendica\Content\Conversation\PostInteractionCounts;
use Friendica\Content\Item as ContentItem;
use Friendica\Content\Smilies;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\RenderedContent;
use Friendica\Core\Protocol;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Event\PreparePostFilterContentEvent;
use Friendica\Model\Item;
use Friendica\Model\Mail;
use Friendica\Model\Post;
use Friendica\Model\Verb;
use Friendica\Network\HTTPException\InternalServerErrorException;
use Friendica\Network\HTTPException\NotFoundException;
use Friendica\Object\Api\Mastodon\Status\FriendicaDeliveryData;
use Friendica\Object\Api\Mastodon\Status\FriendicaExtension;
use Friendica\Object\Api\Mastodon\Status\FriendicaVisibility;
use Friendica\Protocol\Activity;
use Friendica\Protocol\ActivityPub;
use Friendica\Util\ACLFormatter;
use ImagickException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Friendica\Content\Post\Entity\PostMedia;

class Status extends BaseFactory
{
	public function __construct(
		private readonly EventDispatcherInterface $eventDispatcher,
		LoggerInterface $logger,
		private readonly Database $dba,
		private readonly Account $mstdnAccountFactory,
		private readonly Mention $mstdnMentionFactory,
		private readonly Tag $mstdnTagFactory,
		private readonly Card $mstdnCardFactory,
		private readonly Attachment $mstdnAttachmentFactory,
		private readonly Emoji $mstdnEmojiFactory,
		private readonly Poll $mstdnPollFactory,
		private readonly ContentItem $contentItem,
		private readonly ACLFormatter $aclFormatter,
		private readonly RenderedContent $renderedContent,
		private readonly PostInteractionCounts $interactionCounts,
	) {
		parent::__construct($logger);
	}

	/**
	 * @param int  $uriId           Uri-ID of the item
	 * @param int  $uid             Item user
	 * @param bool $reblog          Check for reblogged post
	 * @param bool $in_reply_status Add an "in_reply_status" element
	 * @param int  $level           Recursion level for quotes
	 *
	 * @return \Friendica\Object\Api\Mastodon\Status
	 * @throws InternalServerErrorException
	 * @throws ImagickException|NotFoundException
	 */
	public function createFromUriId(int $uriId, int $uid = 0, bool $reblog = true, bool $in_reply_status = true, int $level = 0): \Friendica\Object\Api\Mastodon\Status
	{
		$fields = ['uri-id', 'uid', 'guid', 'author-id', 'causer-id', 'author-uri-id', 'author-link', 'author-gsid', 'author-network', 'author-alias', 'causer-uri-id', 'post-reason', 'starred', 'app', 'title', 'body', 'raw-body', 'content-warning', 'question-id',
			'created', 'edited', 'commented', 'received', 'changed', 'network', 'thr-parent-id', 'parent-author-id', 'language', 'uri', 'plink', 'private', 'vid', 'gravity', 'featured', 'has-media', 'quote-uri-id',
			'delivery_queue_count', 'delivery_queue_done','delivery_queue_failed', 'allow_cid', 'deny_cid', 'allow_gid', 'deny_gid', 'sensitive', 'postopts', 'parent-uri-id'];
		$item = Post::selectFirst($fields, ['uri-id' => $uriId, 'uid' => [0, $uid]], ['order' => ['uid' => true]]);
		if (!$item) {
			$mail = DBA::selectFirst('mail', ['id'], ['uri-id' => $uriId, 'uid' => $uid]);
			if ($mail) {
				return $this->createFromMailId($mail['id']);
			}
			throw new NotFoundException('Item with URI ID ' . $uriId . ' not found' . ($uid ? ' for user ' . $uid : '.'));
		}

		// The public copy of an activity can be private, it is only visible for users with an own copy
		if (($item['uid'] === 0) && ($item['gravity'] === Item::GRAVITY_ACTIVITY) && ($item['private'] === Item::PRIVATE)) {
			throw new NotFoundException('Item with URI ID ' . $uriId . ' is not visible' . ($uid ? ' for user ' . $uid : '.'));
		}

		$activity_fields = ['uri-id', 'thr-parent-id', 'uri', 'author-id', 'author-uri-id', 'author-link', 'app', 'created', 'network', 'parent-author-id', 'private'];

		if (($item['gravity'] == Item::GRAVITY_ACTIVITY) && ($item['vid'] == Verb::getID(Activity::ANNOUNCE))) {
			$is_reshare = true;
			$account    = $this->mstdnAccountFactory->createFromUriId($item['author-uri-id'], $uid);
			$uriId      = $item['thr-parent-id'];
			$activity   = $item;
			$item       = Post::selectFirst($fields, ['uri-id' => $uriId, 'uid' => [0, $uid]], ['order' => ['uid' => true]]);
			if (!$item) {
				throw new NotFoundException('Item with URI ID ' . $uriId . ' not found' . ($uid ? ' for user ' . $uid : '.'));
			}
			foreach ($activity_fields as $field) {
				$item[$field] = $activity[$field];
			}
		} else {
			$is_reshare = $reblog && !is_null($item['causer-uri-id']) && ($item['causer-id'] != $item['author-id']) && ($item['post-reason'] == Item::PR_ANNOUNCEMENT);
			if ($is_reshare) {
				$activity = Post::selectFirstPost($activity_fields, ['thr-parent-id' => $item['uri-id'], 'author-id' => $item['causer-id'], 'verb' => Activity::ANNOUNCE]);
				if ($activity && ($item['uid'] === 0) && ($activity['private'] === Item::PRIVATE)) {
					// The reshare isn't public, so only the reshared post is displayed
					$is_reshare = false;
				} elseif ($activity) {
					$item = array_merge($item, $activity);
				}
			}
			$account = $this->mstdnAccountFactory->createFromUriId($is_reshare ? $item['causer-uri-id'] : $item['author-uri-id'], $uid);
		}

		$vid_post     = Verb::getID(Activity::POST);
		$vid_announce = Verb::getID(Activity::ANNOUNCE);
		$vid_like     = Verb::getID(Activity::LIKE);
		$vid_dislike  = Verb::getID(Activity::DISLIKE);

		// The counts table has an entry for a verb as long as there is any non deleted post of it, regardless of the visibility.
		// Without an entry there is nothing to count, so the expensive queries on the post view can be skipped.
		$count_rows    = DBA::selectToArray('post-counts', ['vid', 'reaction', 'count'], ['uri-id' => $uriId]);
		$existing_vids = array_column($count_rows, 'vid');
		$activity_vids = [$vid_announce, $vid_like, $vid_dislike];

		// The counts table contains the counts of the public interactions
		$is_public     = in_array((int) $item['private'], [Item::PUBLIC, Item::UNLISTED]);
		$public_counts = [];
		foreach ($count_rows as $count_row) {
			if ($count_row['reaction'] === '') {
				$public_counts[(int) $count_row['vid']] = (int) $count_row['count'];
			}
		}

		$totals = ['reshares' => 0, 'likes' => 0, 'dislikes' => 0];
		if (array_intersect($activity_vids, $existing_vids)) {
			$has_private = Post::exists(['thr-parent-id' => $uriId, 'uid' => [0, $uid], 'gravity' => Item::GRAVITY_ACTIVITY, 'vid' => $activity_vids, 'private' => Item::PRIVATE, 'deleted' => false]);
			if ($has_private) {
				// Activities that aren't public are not part of the counts table. They are counted like in the web interface.
				$totals = $this->interactionCounts->getTotals($uriId, (int) $item['parent-uri-id'], $uid);
			} else {
				// All activities are public, so the counts of the counts table are valid, like in the conversation view.
				$totals = [
					'reshares' => $public_counts[$vid_announce] ?? 0,
					'likes'    => $public_counts[$vid_like]     ?? 0,
					'dislikes' => $public_counts[$vid_dislike]  ?? 0,
				];
			}
		}

		// The quote table is indexed by the quoted post, so the expensive count on the post view is only needed when there are quotes
		$has_quotes     = DBA::exists('post-quote', ['quote-uri-id' => $uriId]);
		$count_quotes   = $has_quotes ? ($this->interactionCounts->getQuoteShares([$uriId], $uid)[$uriId]['total'] ?? 0) : 0;
		$count_announce = $totals['reshares']
			+ ($has_quotes ? Post::countPosts(['quote-uri-id' => $uriId, 'body' => '', 'deleted' => false, 'private' => [Item::PUBLIC, Item::UNLISTED]]) : 0);

		$plain_like    = DBA::mergeConditions(['vid' => $vid_like], ["(`body` IS NULL OR `body` IN ('', ?))", Activity::LIKE]);
		$count_like    = $totals['likes'];
		$count_dislike = $totals['dislikes'];

		$counts = new \Friendica\Object\Api\Mastodon\Status\Counts(
			match (true) {
				$is_public                          => $public_counts[$vid_post] ?? 0,
				in_array($vid_post, $existing_vids) => Post::countPosts(['thr-parent-id' => $uriId, 'gravity' => Item::GRAVITY_COMMENT, 'deleted' => false], []),
				default                             => 0,
			},
			$count_announce,
			$count_like,
			$count_dislike,
			(int) $count_quotes,
		);

		$origin_like = $count_like > 0 && Post::exists(DBA::mergeConditions([
			'thr-parent-id' => $uriId,
			'uid'           => $uid,
			'origin'        => true,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'deleted'       => false,
		], $plain_like));
		$origin_dislike = $count_dislike > 0 && Post::exists([
			'thr-parent-id' => $uriId,
			'uid'           => $uid,
			'origin'        => true,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'vid'           => Verb::getID(Activity::DISLIKE),
			'deleted'       => false,
		]);
		$origin_announce = $count_announce > 0 && (Post::exists([
			'thr-parent-id' => $uriId,
			'uid'           => $uid,
			'origin'        => true,
			'gravity'       => Item::GRAVITY_ACTIVITY,
			'vid'           => Verb::getID(Activity::ANNOUNCE),
			'deleted'       => false,
		]) || Post::exists([
			'quote-uri-id' => $uriId,
			'uid'          => $uid,
			'origin'       => true,
			'body'         => '',
			'deleted'      => false,
		]));
		$userAttributes = new \Friendica\Object\Api\Mastodon\Status\UserAttributes(
			$origin_like,
			$origin_announce,
			Post\ThreadUser::getIgnored($uriId, $uid),
			$item['starred'] && $item['gravity'] == Item::GRAVITY_PARENT,
			$item['featured'],
		);

		$sensitive = (bool) $item['sensitive'];

		$network  = ContactSelector::networkToName($item['network']);
		$sitename = '';
		$platform = '';
		$version  = '';

		if (in_array($item['network'], Protocol::FEDERATED)) {
			$gserver = $this->dba->selectFirst('gserver', ['site_name', 'platform', 'version'], ['id' => $item['author-gsid']]);
			if (!empty($gserver)) {
				$platform = ucfirst((string) $gserver['platform']);
				$version  = $gserver['version'];
				$sitename = $gserver['site_name'];
			}
		}

		if ($platform == '') {
			$platform = ContactSelector::networkToName($item['network'], $item['network'], $item['author-gsid']);
		}


		$event = $this->eventDispatcher->dispatch(
			new PreparePostFilterContentEvent($item, $uid, []),
		);

		if ($this->contentItem->redundantSummary($item['body'], $item['content-warning'])) {
			$item['content-warning'] = '';
		}

		$filter_reasons = $event->getFilterReasons();
		if (!empty($filter_reasons)) {
			$sensitive = true;
			$item['content-warning'] .= ', ' . implode(', ', $filter_reasons);
			$item['content-warning'] = trim($item['content-warning'], ', ');
		}

		$application = new \Friendica\Object\Api\Mastodon\Application($item['app'] ?: $platform);

		$mentions = $this->mstdnMentionFactory->createFromUriId($uriId)->getArrayCopy();
		$tags     = $this->mstdnTagFactory->createFromUriId($uriId);
		if ($item['has-media']) {
			$card        = $this->mstdnCardFactory->createFromUriId($uriId);
			$attachments = $this->mstdnAttachmentFactory->createFromUriId($uriId);
		} else {
			$card        = new \Friendica\Object\Api\Mastodon\Card([]);
			$attachments = [];
		}

		if (!empty($item['question-id'])) {
			$poll = $this->mstdnPollFactory->createFromId($item['question-id'], $uid)->toArray();
		} else {
			$poll = null;
		}

		$quote = self::createQuote($item, $uid, $level);

		$item['body'] = BBCode::removeSharedData($item['body']);

		if (!is_null($item['raw-body'])) {
			$item['raw-body'] = BBCode::removeSharedData($item['raw-body']);
		}

		$emojis = null;
		if (DI::baseUrl()->isLocalUrl($item['uri'])) {
			$used_smilies = Smilies::extractUsedSmilies($item['raw-body'] ?: $item['body'], $normalized);
			if ($item['raw-body']) {
				$item['raw-body'] = $normalized;
			} elseif ($item['body']) {
				$item['body'] = $normalized;
			}
			$emojis = $this->mstdnEmojiFactory->createCollectionFromArray($used_smilies)->getArrayCopy(true);
		} else {
			if (preg_match_all("(\[emoji=(.*?)](.*?)\[/emoji])ism", $item['body'] ?: (string) $item['raw-body'], $matches)) {
				$emojis = $this->mstdnEmojiFactory->createCollectionFromArray(array_combine($matches[2], $matches[1]))->getArrayCopy(true);
			}
		}

		if ($is_reshare) {
			try {
				$reshare = $this->createFromUriId($uriId, $uid, false, false)->toArray();
			} catch (\Exception $exception) {
				DI::logger()->info('Reshare not fetchable', ['uri-id' => $item['uri-id'], 'uid' => $uid, 'exception' => $exception]);
				$reshare = [];
			}
		} else {
			$reshare = [];
		}

		if ($in_reply_status && ($item['gravity'] == Item::GRAVITY_COMMENT)) {
			try {
				$in_reply = $this->createFromUriId($item['thr-parent-id'], $uid, false, false)->toArray();
			} catch (\Exception $exception) {
				DI::logger()->info('Reply post not fetchable', ['uri-id' => $item['uri-id'], 'uid' => $uid, 'exception' => $exception]);
				$in_reply = [];
			}
		} else {
			$in_reply = [];
		}

		$plink = Item::getPlink($item);
		if ($plink) {
			$item['plink'] = $plink['href'];
		}

		$delivery_data   = $uid != $item['uid'] ? null : new FriendicaDeliveryData($item['delivery_queue_count'], $item['delivery_queue_done'], $item['delivery_queue_failed']);
		$visibility_data = $uid != $item['uid'] ? null : new FriendicaVisibility($this->aclFormatter->expand($item['allow_cid']), $this->aclFormatter->expand($item['deny_cid']), $this->aclFormatter->expand($item['allow_gid']), $this->aclFormatter->expand($item['deny_gid']));
		$friendica       = new FriendicaExtension($item['title'] ?? '', $item['changed'], $item['commented'], $item['received'], $counts->dislikes, $origin_dislike, $network, $platform, $version, $sitename, $delivery_data, $visibility_data, $this->renderedContent->convert($item['uri-id'], $item['body'], BBCode::EXTERNAL));

		$emoji_reactions = [];
		foreach (Post\Counts::getReactions($item['uri-id'], $uid) as $reaction) {
			$reaction['account_ids'] = array_map(strval(...), $reaction['account_ids']);
			$emoji_reactions[]       = $reaction;
		}

		return new \Friendica\Object\Api\Mastodon\Status($item, $account, $counts, $userAttributes, $sensitive, $application, $mentions, $tags, $card, $attachments, $in_reply, $reshare, $friendica, $reshare ? '' : $this->renderedContent->convert($item['uri-id'], BBCode::setMentionsToNicknames($item['raw-body'] ?? $item['body']), BBCode::MASTODON_API), $quote, $poll, $emojis, $emoji_reactions);
	}

	/**
	 * Create a quote status object
	 *
	 * @param array $item
	 * @param int   $uid
	 * @param int   $level
	 * @return array
	 */
	private function createQuote(array $item, int $uid, int $level): array
	{
		if (empty($item['quote-uri-id'])) {
			$media = Post\Media::getByURIId($item['uri-id'], [PostMedia::TYPE_ACTIVITY]);
			if (!empty($media)) {
				if (!empty($media['media-uri-id'])) {
					$quote_id = $media['media-uri-id'];
				} else {
					$shared_item = Post::selectFirst(['uri-id'], ['plink' => $media[0]['url'], 'uid' => [$uid, 0]]);
					$quote_id    = $shared_item['uri-id'] ?? 0;
				}
			}
		} else {
			$quote_id = $item['quote-uri-id'];
		}

		if (!empty($quote_id) && ($quote_id != $item['uri-id'])) {
			// Like Mastodon, only the first quote level is delivered completely.
			// A quote inside a quoted status is reduced to a reference, since
			// clients can't handle arbitrarily nested statuses.
			// @see https://github.com/pachli/pachli-android/issues/2406
			if ($level > 0) {
				return [
					'state'            => 'accepted',
					'quoted_status_id' => (string) $quote_id,
				];
			}

			try {
				$quote = [
					'state'         => 'accepted',
					'quoted_status' => $this->createFromUriId($quote_id, $uid, false, false, ++$level)->toArray(),
				];
			} catch (\Exception $exception) {
				DI::logger()->info('Quote not fetchable', ['uri-id' => $item['uri-id'], 'uid' => $uid, 'exception' => $exception]);
				$quote = [];
			}
		} else {
			$quote = [];
		}
		return $quote;
	}

	/**
	 * @param int $id id of the mail
	 *
	 * @return \Friendica\Object\Api\Mastodon\Status
	 * @throws InternalServerErrorException
	 * @throws ImagickException|NotFoundException
	 */
	public function createFromMailId(int $id): \Friendica\Object\Api\Mastodon\Status
	{
		$item = ActivityPub\Transmitter::getItemArrayFromMail($id, true);
		if (empty($item)) {
			throw new NotFoundException('Mail record not found with id: ' . $id);
		}

		// Show the thread as a chain instead of replies to the first message
		foreach (Mail::getThread($item['uid'], $item['parent-uri-id']) as $message) {
			if ($message['uri-id'] == $item['uri-id'] && !empty($message['predecessor'])) {
				$item['thr-parent-id']    = $message['predecessor'];
				$item['parent-author-id'] = $message['predecessor-author-id'];
			}
		}

		$account = $this->mstdnAccountFactory->createFromContactId($item['author-id']);

		$replies = $this->dba->count('mail', ['thr-parent-id' => $item['uri-id'], 'reply' => true]);

		$counts = new \Friendica\Object\Api\Mastodon\Status\Counts($replies, 0, 0, 0);

		$userAttributes = new \Friendica\Object\Api\Mastodon\Status\UserAttributes(false, false, false, false, false);

		$sensitive   = false;
		$application = new \Friendica\Object\Api\Mastodon\Application('');
		$mentions    = [];
		$tags        = [];
		$card        = new \Friendica\Object\Api\Mastodon\Card([]);
		$attachments = [];
		$in_reply    = [];
		$reshare     = [];
		$friendica   = new FriendicaExtension('', null, null, null, 0, false, null, null, null, null, null, null, BBCode::convertForUriId($item['uri-id'], $item['body'], BBCode::EXTERNAL));

		return new \Friendica\Object\Api\Mastodon\Status($item, $account, $counts, $userAttributes, $sensitive, $application, $mentions, $tags, $card, $attachments, $in_reply, $reshare, $friendica, $this->renderedContent->convert($item['uri-id'], BBCode::setMentionsToNicknames($item['raw-body'] ?? $item['body']), BBCode::MASTODON_API));
	}
}
