<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Model;

use Friendica\Contact\LocalRelationship\Entity\LocalRelationship;
use Friendica\Content\ContactSelector;
use Friendica\Content\Image;
use Friendica\Content\Post\Collection\PostMedias;
use Friendica\Content\Post\Entity\PostMedia;
use Friendica\Content\Text\BBCode;
use Friendica\Content\Text\HTML;
use Friendica\Core\Protocol;
use Friendica\Core\Renderer;
use Friendica\Core\System;
use Friendica\Core\Worker;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Event\ArrayFilterEvent;
use Friendica\Model\Post\Category;
use Friendica\Network\HTTPException\InternalServerErrorException;
use Friendica\Network\HTTPException\ServiceUnavailableException;
use Friendica\Post\PollVoting;
use Friendica\Protocol\Activity;
use Friendica\Protocol\ActivityPub;
use Friendica\Protocol\ActivityPub\Processor;
use Friendica\Protocol\Delivery;
use Friendica\Protocol\Diaspora;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\EmojiReaction;
use Friendica\Util\Map;
use Friendica\Util\Network;
use Friendica\Util\Proxy;
use Friendica\Util\Strings;
use GuzzleHttp\Psr7\Uri;

class Item
{
	// Posting types, inspired by https://www.w3.org/TR/activitystreams-vocabulary/#object-types
	public const PT_ARTICLE       = 0;
	public const PT_NOTE          = 1;
	public const PT_PAGE          = 2;
	public const PT_IMAGE         = 16;
	public const PT_AUDIO         = 17;
	public const PT_VIDEO         = 18;
	public const PT_DOCUMENT      = 19;
	public const PT_EVENT         = 32;
	public const PT_POLL          = 33;
	public const PT_PERSONAL_NOTE = 128;

	// Posting reasons (Why had a post been stored for a user?)
	public const PR_NONE         = 0;
	public const PR_TAG          = 64;
	public const PR_TO           = 65;
	public const PR_CC           = 66;
	public const PR_BTO          = 67;
	public const PR_BCC          = 68;
	public const PR_FOLLOWER     = 69;
	public const PR_ANNOUNCEMENT = 70;
	public const PR_COMMENT      = 71;
	public const PR_STORED       = 72;
	public const PR_GLOBAL       = 73;
	public const PR_RELAY        = 74;
	public const PR_FETCHED      = 75;
	public const PR_COMPLETION   = 76;
	public const PR_DIRECT       = 77;
	public const PR_ACTIVITY     = 78;
	public const PR_DISTRIBUTE   = 79;
	public const PR_PUSHED       = 80;
	public const PR_LOCAL        = 81;
	public const PR_AUDIENCE     = 82;
	public const PR_CHANNEL      = 83;

	// system.accept_only_sharer setting values
	public const COMPLETION_NONE    = 1;
	public const COMPLETION_COMMENT = 0;
	public const COMPLETION_LIKE    = 2;

	// Field list that is used to display the items
	public const DISPLAY_FIELDLIST = [
		'uid', 'id', 'parent', 'guid', 'network', 'protocol', 'gravity',
		'uri-id', 'uri', 'thr-parent-id', 'thr-parent', 'parent-uri-id', 'parent-uri', 'conversation',
		'commented', 'created', 'edited', 'received', 'verb', 'object-type', 'postopts', 'plink',
		'wall', 'private', 'starred', 'origin', 'parent-origin', 'title', 'body', 'language', 'sensitive',
		'content-warning', 'location', 'coord', 'app', 'rendered-hash', 'rendered-html', 'object',
		'quote-uri', 'quote-uri-id', 'allow_cid', 'allow_gid', 'deny_cid', 'deny_gid', 'mention', 'global',
		'author-id', 'author-link', 'author-alias', 'author-name', 'author-avatar', 'author-network', 'author-updated', 'author-gsid', 'author-baseurl', 'author-addr', 'author-uri-id',
		'owner-id', 'owner-link', 'owner-alias', 'owner-name', 'owner-avatar', 'owner-network', 'owner-contact-type', 'owner-updated', 'owner-gsid',
		'causer-id', 'causer-link', 'causer-alias', 'causer-name', 'causer-avatar', 'causer-contact-type', 'causer-network', 'causer-gsid',
		'contact-id', 'contact-uid', 'contact-link', 'contact-name', 'contact-avatar',
		'writable', 'restrictions', 'self', 'cid', 'alias', 'post-reason', 'post-type', 'featured',
		'event-created', 'event-edited', 'event-start', 'event-finish',
		'event-summary', 'event-desc', 'event-location', 'event-type',
		'event-nofinish', 'event-ignore', 'event-id',
		'question-id', 'question-multiple', 'question-voters', 'question-end-time',
		'has-categories', 'has-media',
		'delivery_queue_count', 'delivery_queue_done', 'delivery_queue_failed',
	];

	// Field list that is used to deliver items via the protocols
	public const DELIVER_FIELDLIST = [
		'uid', 'id', 'parent', 'uri-id', 'uri', 'thr-parent', 'parent-uri', 'guid',
		'parent-guid', 'conversation', 'received', 'created', 'edited', 'verb', 'object-type', 'object', 'target',
		'private', 'title', 'content-warning', 'body', 'raw-body', 'language', 'location', 'coord', 'app', 'sensitive',
		'inform', 'deleted', 'extid', 'post-type', 'post-reason', 'gravity',
		'allow_cid', 'allow_gid', 'deny_cid', 'deny_gid',
		'author-id', 'author-addr', 'author-link', 'author-name', 'author-avatar', 'owner-id', 'owner-link', 'contact-uid',
		'signed_text', 'network', 'wall', 'contact-id', 'plink', 'origin',
		'thr-parent-id', 'parent-uri-id', 'quote-uri', 'quote-uri-id', 'postopts', 'pubmail',
		'event-created', 'event-edited', 'event-start', 'event-finish',
		'event-summary', 'event-desc', 'event-location', 'event-type',
		'event-nofinish', 'event-ignore', 'event-id',
	];

	// All fields in the item table
	public const ITEM_FIELDLIST = [
		'id', 'uid', 'parent', 'uri', 'parent-uri', 'thr-parent',
		'guid', 'uri-id', 'parent-uri-id', 'thr-parent-id', 'conversation', 'vid',
		'quote-uri', 'quote-uri-id', 'contact-id', 'wall', 'gravity', 'extid', 'psid',
		'created', 'edited', 'commented', 'received', 'changed', 'verb',
		'postopts', 'plink', 'resource-id', 'event-id', 'inform',
		'allow_cid', 'allow_gid', 'deny_cid', 'deny_gid', 'post-type', 'post-reason',
		'private', 'pubmail', 'visible', 'starred',
		'unseen', 'deleted', 'origin', 'mention', 'global', 'network',
		'title', 'content-warning', 'body', 'language', 'location', 'coord', 'app',
		'rendered-hash', 'rendered-html', 'object-type', 'object', 'target-type', 'target',
		'author-id', 'author-link', 'author-name', 'author-avatar', 'author-network',
		'owner-id', 'owner-link', 'owner-name', 'owner-avatar', 'causer-id',
	];

	// List of all verbs that don't need additional content data.
	// Never reorder or remove entries from this list. Just add new ones at the end, if needed.
	public const ACTIVITIES = [
		Activity::LIKE, Activity::DISLIKE,
		Activity::ATTEND, Activity::ATTENDNO, Activity::ATTENDMAYBE,
		Activity::FOLLOW,
		Activity::ANNOUNCE,
	];

	// Privacy levels
	public const PUBLIC   = 0;
	public const PRIVATE  = 1;
	public const UNLISTED = 2;

	// Item weight for query ordering
	public const GRAVITY_PARENT   = 0;
	public const GRAVITY_ACTIVITY = 3;
	public const GRAVITY_COMMENT  = 6;
	public const GRAVITY_UNKNOWN  = 9;

	// Restrictions
	public const CANT_REPLY    = 1;
	public const CANT_LIKE     = 2;
	public const CANT_ANNOUNCE = 4;
	public const CANT_QUOTE    = 8;

	// Number of non-visual attachments from which the list is collapsed by default
	public const ATTACHMENTS_COLLAPSED = 4;

	/**
	 * Update existing item entries
	 *
	 * @param array $fields    The fields that are to be changed
	 * @param array $condition The condition for finding the item entries
	 *
	 * In the future we may have to change permissions as well.
	 * Then we had to add the user id as third parameter.
	 *
	 * A return value of "0" doesn't mean an error - but that 0 rows had been changed.
	 *
	 * @return integer|boolean number of affected rows - or "false" if there was an error
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function update(array $fields, array $condition)
	{
		if (empty($condition) || empty($fields)) {
			return false;
		}

		if (isset($fields['extid'])) {
			$fields['external-id'] = ItemURI::getIdByURI($fields['extid']);
		}

		if (!empty($fields['replies'])) {
			$fields['replies-id'] = ItemURI::getIdByURI($fields['replies']);
		}

		if (!empty($fields['verb'])) {
			$fields['vid'] = Verb::getID($fields['verb']);
		}

		$previous = [];
		if (!empty($fields['edited'])) {
			$previous = Post::selectFirst(['edited'], $condition);
		}

		if (!empty($fields['body'])) {
			$fields['body'] = self::setHashtags($fields['body']);
		}

		$rows = Post::update($fields, $condition);
		if (is_bool($rows)) {
			return $rows;
		}

		// We only need to call the line by line update for specific fields
		if (
			empty($fields['body']) && empty($fields['file'])
			&& empty($fields['attach']) && empty($fields['edited'])
		) {
			return $rows;
		}

		DI::logger()->info('Updating per single row method', ['fields' => $fields, 'condition' => $condition]);

		$items = Post::select(['id', 'origin', 'uri-id', 'uid', 'author-network', 'quote-uri-id'], $condition);

		$notify_items = [];

		while ($item = DBA::fetch($items)) {
			if (!empty($fields['body'])) {
				if (!empty($item['quote-uri-id'])) {
					$fields['body'] = BBCode::removeSharedData($fields['body']);

					if (!empty($fields['raw-body'])) {
						$fields['raw-body'] = BBCode::removeSharedData($fields['raw-body']);
					}
				}

				$content_fields = ['raw-body' => trim($fields['raw-body'] ?? $fields['body'])];

				if ($item['origin'] && empty($item['quote-uri-id'])) {
					$quote_id = Post\Media::getActivityUriId($item['uri-id']);
					if (!empty($quote_id)) {
						DI::logger()->notice('Found attached post', ['id' => $quote_id, 'guid' => $item['guid'], 'uri-id' => $item['uri-id']]);
						$content_fields['quote-uri-id'] = $quote_id;
					}
				}

				// Remove all media attachments from the body and store them in the post-media table
				// @todo On shared postings (Diaspora style and commented reshare) don't fetch content from the shared part
				$content_fields['raw-body'] = Post\Media::insertFromBody($item['uri-id'], $content_fields['raw-body']);
				$content_fields['raw-body'] = self::setHashtags($content_fields['raw-body']);

				Post\Media::insertFromRelevantUrl($item['uri-id'], $content_fields['raw-body'], $fields['body'], $item['author-network']);

				Post\Media::insertFromAttachmentData($item['uri-id'], $fields['body']);
				$content_fields['raw-body'] = BBCode::removeAttachment($content_fields['raw-body']);

				Post\Content::update($item['uri-id'], $content_fields);

				$searchtext = Post\Engagement::getSearchTextForUriId($item['uri-id'], true);
				DBA::update('post-engagement', ['searchtext' => $searchtext], ['uri-id' => $item['uri-id']]);
				Post\SearchIndex::update($item['uri-id']);
			}

			if (!empty($fields['file'])) {
				Post\Category::storeTextByURIId($item['uri-id'], $item['uid'], $fields['file']);
			}

			if (!empty($fields['attach'])) {
				Post\Media::insertFromAttachment($item['uri-id'], $fields['attach']);
			}

			// We only need to notify others when it is an original entry from us.
			// Only call the notifier when the item had been edited and records had been changed.
			if ($item['origin'] && !empty($fields['edited']) && ($previous['edited'] != $fields['edited'])) {
				$notify_items[] = $item['id'];
			}
		}

		DBA::close($items);

		foreach ($notify_items as $notify_item) {
			$post = Post::selectFirst([], ['id' => $notify_item]);

			if ($post['gravity'] != self::GRAVITY_PARENT) {
				$signed = Diaspora::createCommentSignature($post);
				if (!empty($signed)) {
					DBA::replace('diaspora-interaction', ['uri-id' => $post['uri-id'], 'interaction' => json_encode($signed)]);
				}
			}

			Worker::add(Worker::PRIORITY_HIGH, 'Notifier', Delivery::POST, (int) $post['uri-id'], (int) $post['uid']);
		}

		return $rows;
	}

	/**
	 * Delete an item and notify others about it - if it was ours
	 *
	 * @param array   $condition The condition for finding the item entries
	 * @param integer $priority  Priority for the notification
	 * @return void
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function markForDeletion(array $condition, int $priority = Worker::PRIORITY_HIGH)
	{
		$items = Post::select(['id'], $condition);
		while ($item = Post::fetch($items)) {
			self::markForDeletionById($item['id'], $priority);
		}
		DBA::close($items);
	}

	/**
	 * Delete an item for an user and notify others about it - if it was ours
	 *
	 * @param array   $condition The condition for finding the item entries
	 * @param integer $uid       User who wants to delete this item
	 * @return void
	 * @deprecated 2026.11 - Use \Friendica\Post\Deletion::deleteForUser() instead
	 * @see \Friendica\Post\Deletion::deleteForUser()
	 */
	public static function deleteForUser(array $condition, int $uid)
	{
		DI::postDeletion()->deleteForUser($condition, $uid);
	}

	/**
	 * Mark an item for deletion, delete related data and notify others about it - if it was ours
	 *
	 * @param integer $item_id
	 * @param integer $priority Priority for the notification
	 * @return boolean success
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 */
	public static function markForDeletionById(int $item_id, int $priority = Worker::PRIORITY_HIGH): bool
	{
		DI::logger()->info('Mark item for deletion by id', ['id' => $item_id]);
		// locate item to be deleted
		$fields = [
			'id', 'uri', 'uri-id', 'uid', 'parent', 'parent-uri-id', 'origin',
			'thr-parent-id', 'deleted', 'resource-id', 'event-id', 'vid', 'body',
			'verb', 'object-type', 'object', 'target', 'contact-id', 'psid', 'gravity',
		];
		$item = Post::selectFirst($fields, ['id' => $item_id]);
		if (!DBA::isResult($item)) {
			DI::logger()->info('Item not found.', ['id' => $item_id]);
			return false;
		}

		if ($item['deleted']) {
			DI::logger()->info('Item has already been marked for deletion.', ['id' => $item_id]);
			return false;
		}

		$parent = Post::selectFirst(['origin'], ['id' => $item['parent']]);
		if (!DBA::isResult($parent)) {
			$parent = ['origin' => false];
		}

		// clean up categories and tags so they don't end up as orphans
		Post\Category::deleteByURIId($item['uri-id'], $item['uid']);

		/*
		 * If item is a link to a photo resource, nuke all the associated photos
		 * (visitors will not have photo resources)
		 * This only applies to photos uploaded from the photos page. Photos inserted into a post do not
		 * generate a resource-id and therefore aren't intimately linked to the item.
		 */
		/// @TODO: this should first check if photo is used elsewhere
		if ($item['resource-id']) {
			Photo::delete(['resource-id' => $item['resource-id'], 'uid' => $item['uid']]);
		}

		// If item is a link to an event, delete the event.
		// The posts are unlinked first, the foreign key would delete them before the Notifier can announce the deletion.
		if (intval($item['event-id'])) {
			Post::update(['event-id' => null], ['event-id' => $item['event-id']]);
			Event::delete($item['event-id']);
		}

		// Set the item to "deleted"
		$item_fields = ['deleted' => true, 'edited' => DateTimeFormat::utcNow(), 'changed' => DateTimeFormat::utcNow()];
		Post::update($item_fields, ['id' => $item['id']]);

		Post\Category::storeTextByURIId($item['uri-id'], $item['uid'], '');

		if (!Post::exists(["`uri-id` = ? AND `uid` != 0 AND NOT `deleted`", $item['uri-id']])) {
			self::markForDeletion(['uri-id' => $item['uri-id'], 'uid' => 0, 'deleted' => false], $priority);
		}

		if ($item['gravity'] == self::GRAVITY_PARENT && !Post::exists(["`uri-id` = ? AND NOT `deleted`", $item['uri-id']])) {
			Post\Engagement::delete($item['uri-id']);
		}

		Post\DeliveryData::delete($item['uri-id']);

		// If it's the parent of a comment thread, kill all the kids
		if ($item['gravity'] == self::GRAVITY_PARENT && !is_null($item['parent'])) {
			self::markForDeletion(['parent' => $item['parent'], 'deleted' => false], $priority);
		}

		if ($item['uid'] == 0 && $item['gravity'] == self::GRAVITY_PARENT) {
			$posts = DI::keyValue()->get('nodeinfo_total_posts') ?? 0;
			DI::keyValue()->set('nodeinfo_total_posts', $posts - 1);
		} elseif ($item['uid'] == 0 && $item['gravity'] == self::GRAVITY_COMMENT) {
			$comments = DI::keyValue()->get('nodeinfo_total_comments') ?? 0;
			DI::keyValue()->set('nodeinfo_total_comments', $comments - 1);
		}

		// Is it our comment and/or our thread?
		if (($item['origin'] || $parent['origin']) && ($item['uid'] != 0)) {
			if ($item['origin'] && $item['gravity'] == self::GRAVITY_PARENT) {
				$posts = DI::keyValue()->get('nodeinfo_local_posts') ?? 0;
				DI::keyValue()->set('nodeinfo_local_posts', $posts - 1);
			} elseif ($item['origin'] && $item['gravity'] == self::GRAVITY_COMMENT) {
				$comments = DI::keyValue()->get('nodeinfo_local_comments') ?? 0;
				DI::keyValue()->set('nodeinfo_local_comments', $comments - 1);
			}

			// When we delete the original post we will delete all existing copies on the server as well
			self::markForDeletion(['uri-id' => $item['uri-id'], 'deleted' => false], $priority);

			// send the notification upstream/downstream
			if ($priority) {
				Worker::add(['priority' => $priority, 'dont_fork' => true], 'Notifier', Delivery::DELETION, (int) $item['uri-id'], (int) $item['uid']);
			}
		} elseif ($item['uid'] != 0) {
			Post\User::update($item['uri-id'], $item['uid'], ['hidden' => true]);
			Post\ThreadUser::update($item['uri-id'], $item['uid'], ['hidden' => true]);
		}

		DI::notify()->deleteForItem($item['uri-id']);
		DI::notification()->deleteForItem($item['uri-id']);

		if (in_array($item['gravity'], [self::GRAVITY_ACTIVITY, self::GRAVITY_COMMENT])) {
			Post\Counts::update($item['thr-parent-id'], $item['parent-uri-id'], $item['vid'], $item['verb'], $item['body']);
		}

		DI::logger()->info('Item has been marked for deletion.', ['id' => $item_id]);

		return true;
	}

	/**
	 * Mastodon knows only one favourite per account, so there is only one "Like" per user and post.
	 * Every further Like with an emoji is stored (and sent) as an "EmojiReact".
	 *
	 * @param array $item Item that is about to be stored
	 * @return string Verb of the item
	 */
	private static function getVerbForLike(array $item): string
	{
		$verb = $item['verb'] ?? '';

		if (($item['gravity'] != self::GRAVITY_ACTIVITY) || ($verb != Activity::LIKE) || !EmojiReaction::isReaction((string) ($item['body'] ?? ''))) {
			return $verb;
		}

		$exists = Post::exists(DBA::mergeConditions(
			['thr-parent-id' => $item['thr-parent-id'], 'author-id' => $item['author-id'], 'uid' => $item['uid'], 'gravity' => self::GRAVITY_ACTIVITY, 'vid' => Verb::getID(Activity::LIKE), 'deleted' => false],
			['NOT `uri-id` = ?', $item['uri-id']],
		));
		if (!$exists) {
			return $verb;
		}

		DI::logger()->debug('There already is a like from this author, storing the reaction as an emoji reaction', ['uri-id' => $item['uri-id'], 'thr-parent-id' => $item['thr-parent-id'], 'author-id' => $item['author-id']]);
		return Activity::EMOJIREACT;
	}

	/**
	 * Returns contact id from given item record
	 *
	 * @param array $item Item record
	 * @return int Contact id
	 */
	private static function contactId(array $item): int
	{
		if ($item['uid'] == 0) {
			return $item['owner-id'];
		}

		if ($item['origin']) {
			$owner = User::getOwnerDataById($item['uid']);
			return $owner['id'];
		}

		$contact_id      = 0;
		$user_contact_id = 0;
		foreach (['group-link', 'causer-link', 'owner-link', 'author-link'] as $field) {
			if (empty($item[$field])) {
				continue;
			}
			if (!$user_contact_id && Contact::isSharingByURL($item[$field], $item['uid'], true)) {
				$user_contact_id = Contact::getIdForURL($item[$field], $item['uid']);
			} elseif (!$contact_id) {
				$contact_id = Contact::getIdForURL($item[$field]);
			}
		}

		if ($user_contact_id) {
			return $user_contact_id;
		}

		if (!empty($item['causer-id']) && Contact::isSharing($item['causer-id'], $item['uid'], true)) {
			$ucid = Contact::getUserContactId($item['causer-id'], $item['uid']);
			if ($ucid) {
				return $ucid;
			}
		}

		if ($contact_id) {
			return $contact_id;
		}

		DI::logger()->warning('contact-id could not be fetched, using self contact instead.', ['uid' => $item['uid'], 'item' => $item]);
		$self = Contact::selectFirst(['id'], ['self' => true, 'uid' => $item['uid']]);
		return $self['id'];
	}

	/**
	 * Write an item array into a spool file to be inserted later.
	 * This command is called whenever there are issues storing an item.
	 *
	 * @param array $item The item fields that are to be inserted
	 * @throws \Exception
	 */
	private static function spool(array $item)
	{
		// Now we store the data in the spool directory
		// We use "microtime" to keep the arrival order and "mt_rand" to avoid duplicates
		$file = 'item-' . round(microtime(true) * 10000) . '-' . mt_rand() . '.msg';

		$spoolpath = System::getSpoolPath();
		if ($spoolpath != '') {
			$spool = $spoolpath . '/' . $file;

			file_put_contents($spool, json_encode($item));
			DI::logger()->warning("Item wasn't stored - Item was spooled into file", ['file' => $file]);
		}
	}

	/**
	 * Check if the item array is valid
	 *
	 * @param array $item Item record
	 * @return boolean item is valid
	 */
	public static function isValid(array $item): bool
	{
		// When there is no content then we don't post it
		if (($item['body'] . $item['title'] == '') && empty($item['quote-uri-id']) && empty($item['attachments']) && (empty($item['uri-id']) || !Post\Media::existsByURIId($item['uri-id']))) {
			DI::logger()->notice('No body, no title.');
			return false;
		}

		if (!empty($item['uid'])) {
			$owner = User::getOwnerDataById($item['uid'], false);
			if (!$owner) {
				DI::logger()->warning('Missing item user owner data', ['uid' => $item['uid']]);
				return false;
			}

			if ($owner['account_expired'] || $owner['account_removed']) {
				DI::logger()->notice('Item user has been deleted/expired/removed', ['uid' => $item['uid'], 'deleted' => $owner['deleted'], 'account_expired' => $owner['account_expired'], 'account_removed' => $owner['account_removed']]);
				return false;
			}
		}

		if (!empty($item['author-id']) && Contact::isBlocked($item['author-id'])) {
			DI::logger()->notice('Author is blocked node-wide', ['author-link' => $item['author-link'], 'item-uri' => $item['uri']]);
			return false;
		}

		if (!empty($item['author-link']) && Network::isUriBlocked(new Uri($item['author-link']))) {
			DI::logger()->notice('Author server is blocked', ['author-link' => $item['author-link'], 'item-uri' => $item['uri']]);
			return false;
		}

		if (!empty($item['owner-id']) && Contact::isBlocked($item['owner-id'])) {
			DI::logger()->notice('Owner is blocked node-wide', ['owner-link' => $item['owner-link'], 'item-uri' => $item['uri']]);
			return false;
		}

		if (!empty($item['owner-link']) && Network::isUriBlocked(new Uri($item['owner-link']))) {
			DI::logger()->notice('Owner server is blocked', ['owner-link' => $item['owner-link'], 'item-uri' => $item['uri']]);
			return false;
		}

		if ($item['verb'] == Activity::FOLLOW) {
			if (!$item['origin'] && ($item['author-id'] == Contact::getPublicIdByUserId($item['uid']))) {
				// Our own follow request can be relayed to us. We don't store it to avoid notification chaos.
				DI::logger()->info("Follow: Don't store not origin follow request", ['parent-uri' => $item['parent-uri']]);
				return false;
			}

			$condition = [
				'verb'       => Activity::FOLLOW, 'uid' => $item['uid'],
				'parent-uri' => $item['parent-uri'], 'author-id' => $item['author-id'],
			];
			if (Post::exists($condition)) {
				// It happens that we receive multiple follow requests by the same author - we only store one.
				DI::logger()->info('Follow: Found existing follow request from author', ['author-id' => $item['author-id'], 'parent-uri' => $item['parent-uri']]);
				return false;
			}
		}

		return true;
	}

	/**
	 * Fetch the uri-id of the parent for the given uri-id
	 *
	 * @param integer $uriid
	 * @return integer
	 */
	public static function getParent(int $uriid): int
	{
		$thread_parent = Post::selectFirstPost(['thr-parent-id', 'gravity'], ['uri-id' => $uriid]);
		if (empty($thread_parent)) {
			return 0;
		}

		if ($thread_parent['gravity'] == Item::GRAVITY_PARENT) {
			return $uriid;
		}

		return self::getParent($thread_parent['thr-parent-id']);
	}

	/**
	 * Inserts item record
	 *
	 * @param array $item Item array to be inserted
	 * @param int   $notify Notification (type?)
	 * @param bool  $post_local (???)
	 * @return int Zero means error, otherwise primary key (id) is being returned
	 */
	public static function insert(array $item, int $notify = 0, bool $post_local = true): int
	{
		$itemHelper = new ItemHelper(
			DI::contentItem(),
			DI::activity(),
			DI::logger(),
			DI::dba(),
			DI::postUriGenerator(),
			DI::baseUrl(),
		);

		$orig_item = $item;

		$priority = Worker::PRIORITY_HIGH;

		$copy_permissions    = false;
		$defined_permissions = isset($item['allow_cid']) && isset($item['allow_gid']) && isset($item['deny_cid']) && isset($item['deny_gid']) && isset($item['private']);

		// If it is a posting where users should get notifications, then define it as wall posting
		if ($notify > 0) {
			/** @var array<string,mixed> */
			$item = $itemHelper->prepareOriginPost($item);

			if (in_array($notify, Worker::PRIORITIES)) {
				$priority = $notify;
			}

			// Mastodon style API visibility
			if (isset($item['visibility'])) {
				$copy_permissions = $item['visibility'] === 'private';
				unset($item['visibility']);
			} else {
				$copy_permissions = !$defined_permissions;
			}
		} else {
			$item['network'] = trim((string) ($item['network'] ?? '') ?: Protocol::PHANTOM);
		}

		/** @var array<string,mixed> */
		$item = $itemHelper->prepareItemData($item, (bool) $notify);

		// Store conversation data
		$source = $item['source'] ?? '';
		unset($item['conversation-uri']);
		unset($item['conversation-href']);
		unset($item['source']);

		/*
		 * Do we already have this item?
		 * We have to check several networks since Friendica posts could be repeated
		 * via Diaspora.
		 */
		$duplicate = $itemHelper->getDuplicateID($item);
		if ($duplicate) {
			return $duplicate;
		}

		// Additional duplicate checks
		/// @todo Check why the first duplication check returns the item number and the second a 0
		if ($itemHelper->isDuplicate($item)) {
			return 0;
		}

		$item['post-type'] ??= empty($item['title']) ? self::PT_NOTE : self::PT_ARTICLE;

		$uid = intval($item['uid']);

		// Communities aren't working with the Diaspora protocol
		if (($uid != 0) && ($item['network'] == Protocol::DIASPORA)) {
			$user = User::getById($uid, ['account-type']);
			if ($user['account-type'] == Contact::TYPE_COMMUNITY) {
				DI::logger()->info('Community posts are not supported via Diaspora');
				return 0;
			}
		}

		/** @var array<string,mixed> */
		$item = $itemHelper->validateItemData($item);

		// Ensure that there is an avatar cache
		Contact::checkAvatarCache($item['author-id']);
		Contact::checkAvatarCache($item['owner-id']);

		$item['contact-id'] = self::contactId($item);

		if (
			!empty($item['direction']) && in_array($item['direction'], [Conversation::PUSH, Conversation::RELAY])
			&& empty($item['origin']) && DI::contentItem()->isTooOld($item['created'], $item['uid'])
		) {
			DI::logger()->info('Item is too old', ['item' => $item]);
			return 0;
		}

		if (!self::isValid($item)) {
			return 0;
		}

		if ($item['gravity'] !== self::GRAVITY_PARENT) {
			$toplevel_parent = $itemHelper->getTopLevelParent($item);
			if (empty($toplevel_parent)) {
				return 0;
			}

			$parent_id     = (int) $toplevel_parent['id'];
			$item          = $itemHelper->handleToplevelParent($item, $toplevel_parent, $defined_permissions);
			$parent_origin = $toplevel_parent['origin'];

			Post\ThreadUser::ensure($toplevel_parent['uri-id'], $toplevel_parent['uid'], $parent_id);
		} else {
			$parent_id     = 0;
			$parent_origin = $item['origin'];

			if ($item['wall'] && empty($item['context'])) {
				$item['context'] = $item['parent-uri'] . '#context';
			}

			if ($item['wall'] && empty($item['conversation'])) {
				$item['conversation'] = $item['parent-uri'] . '#context';
			}
		}

		if ($item['origin']) {
			if (
				Photo::setPermissionFromBody($item['body'], $item['uid'], $item['contact-id'], $item['allow_cid'], $item['allow_gid'], $item['deny_cid'], $item['deny_gid'])
				&& ($item['object-type'] != Activity\ObjectType::EVENT)
			) {
				$item['object-type'] = Activity\ObjectType::IMAGE;
			}
		}

		$item['parent-uri-id'] = ItemURI::getIdByURI($item['parent-uri']);
		$item['thr-parent-id'] = ItemURI::getIdByURI($item['thr-parent']);

		$item['verb'] = self::getVerbForLike($item);

		// Local comments on a sensitive post are sensitive as well
		if ($item['origin'] && ($item['gravity'] == self::GRAVITY_COMMENT) && empty($item['sensitive']) && Post::exists(['uri-id' => $item['thr-parent-id'], 'sensitive' => true])) {
			$item['sensitive'] = true;
		}

		// Local comments on a public post that is addressed to an audience (group) are unlisted
		if (Tag::isUnlistedGroupReply($item)) {
			$item['private'] = self::UNLISTED;
		}

		if (!empty($item['conversation']) && empty($item['conversation-id'])) {
			$item['conversation-id'] = ItemURI::getIdByURI($item['conversation']);
		}

		if (!empty($item['context']) && empty($item['context-id'])) {
			$item['context-id'] = ItemURI::getIdByURI($item['context']);
		}

		// Is this item available in the global items (with uid=0)?
		if ($item['uid'] == 0) {
			$item['global'] = true;

			// Set the global flag on all items if this was a global item entry
			Post::update(['global' => true], ['uri-id' => $item['uri-id']]);
		} else {
			$item['global'] = Post::exists(['uid' => 0, 'uri-id' => $item['uri-id']]);
		}

		// ACL settings
		if (!$defined_permissions && !empty($item['allow_cid'] . $item['allow_gid'] . $item['deny_cid'] . $item['deny_gid'])) {
			$item['private'] = self::PRIVATE;
		}

		$eventDispatcher = DI::eventDispatcher();

		if ($notify && $post_local) {
			$item['edit']   = false;
			$item['parent'] = $parent_id;

			// Trigger automatic reactions for addons
			$item['api_source'] ??= true;

			// We have to tell the hooks who we are - this really should be improved
			if (!DI::userSession()->getLocalUserId()) {
				$_SESSION['authenticated'] = true;
				$_SESSION['uid']           = $uid;
				$dummy_session             = true;
			} else {
				$dummy_session = false;
			}

			$hook_data = [
				'item' => $item,
			];

			$hook_data = $eventDispatcher->dispatch(
				new ArrayFilterEvent(ArrayFilterEvent::INSERT_POST_LOCAL, $hook_data),
			)->getArray();

			/** @var array<string,mixed> */
			$item = $hook_data['item'] ?? $item;

			if ($dummy_session) {
				unset($_SESSION['authenticated']);
				unset($_SESSION['uid']);
			}
		} elseif (!$notify) {
			/** @var array<string,mixed> */
			$item = $eventDispatcher->dispatch(
				new ArrayFilterEvent(ArrayFilterEvent::INSERT_POST_REMOTE, $item),
			)->getArray();
		}

		if (!empty($item['cancel'])) {
			DI::logger()->notice('post cancelled by addon.');
			return 0;
		}

		if (empty($item['vid']) && !empty($item['verb'])) {
			$item['vid'] = Verb::getID($item['verb']);
		}

		// Creates or assigns the permission set
		$item['psid'] = DI::permissionSet()->selectOrCreate(
			DI::permissionSetFactory()->createFromString(
				$item['uid'],
				$item['allow_cid'],
				$item['allow_gid'],
				$item['deny_cid'],
				$item['deny_gid'],
			),
		)->id;

		if (!empty($item['extid'])) {
			$item['external-id'] = ItemURI::getIdByURI($item['extid']);
		}

		if (!empty($item['replies'])) {
			$item['replies-id'] = ItemURI::getIdByURI($item['replies']);
		}

		if ($item['verb'] == Activity::ANNOUNCE) {
			self::setOwnerforResharedItem($item);
		}

		if (isset($item['attachments'])) {
			foreach ($item['attachments'] as $attachment) {
				$attachment['uri-id'] = $item['uri-id'];
				Post\Media::insert($attachment);
			}
			unset($item['attachments']);
		}

		if (isset($item['question'])) {
			DI::pollEditing()->create($item['uri-id'], $item['question']);
			unset($item['question']);
		}

		if (empty($item['quote-uri-id'])) {
			$quote_id = DI::postFetcher()->getQuoteUriId($item['body']);
			if (!empty($quote_id)) {
				// This is one of these "should not happen" situations.
				// The protocol implementations should already have done this job.
				DI::logger()->notice('Quote-uri-id detected in post', ['id' => $quote_id, 'guid' => $item['guid'], 'uri-id' => $item['uri-id']]);
				$item['quote-uri-id'] = $quote_id;
			}
		}

		if (!empty($item['quote-uri-id']) && ($item['quote-uri-id'] == $item['uri-id'])) {
			DI::logger()->info('Quote-Uri-Id is identical to Uri-Id', ['uri-id' => $item['uri-id'], 'guid' => $item['guid']]);
			unset($item['quote-uri-id']);
		}

		if (!empty($item['quote-uri-id'])) {
			$item['raw-body'] = BBCode::removeSharedData($item['raw-body']);
			$item['body']     = BBCode::removeSharedData($item['body']);
		}

		// Remove all media attachments from the body and store them in the post-media table
		$item['raw-body'] = Post\Media::insertFromBody($item['uri-id'], $item['raw-body']);
		$item['raw-body'] = self::setHashtags($item['raw-body']);

		$author = Contact::getById($item['author-id'], ['network']);
		Post\Media::insertFromRelevantUrl($item['uri-id'], $item['raw-body'], $item['body'], $author['network'] ?? '');

		Post\Media::insertFromAttachmentData($item['uri-id'], $item['body']);
		$item['body']     = BBCode::removeAttachment($item['body']);
		$item['raw-body'] = BBCode::removeAttachment($item['raw-body']);

		// Check for hashtags in the body and repair or add hashtag links
		$item['body'] = self::setHashtags($item['body']);

		$notify_type = Delivery::POST;

		// Filling item related side tables
		if (!empty($item['attach'])) {
			Post\Media::insertFromAttachment($item['uri-id'], $item['attach']);
		}

		if ($item['origin'] && empty($item['quote-uri-id'])) {
			$quote_id = Post\Media::getActivityUriId($item['uri-id']);
			if (!empty($quote_id)) {
				DI::logger()->notice('Found attached post', ['id' => $quote_id, 'guid' => $item['guid'], 'uri-id' => $item['uri-id']]);
				$item['quote-uri-id'] = $quote_id;
			}
		}

		$item = self::storeEvent($item);

		if (empty($item['causer-id'])) {
			unset($item['causer-id']);
		}

		if (in_array($item['network'], [Protocol::ACTIVITYPUB, Protocol::DFRN])) {
			$content_warning = BBCode::getAbstract($item['body'], Protocol::ACTIVITYPUB);
			if (!empty($content_warning) && empty($item['content-warning'])) {
				$item['content-warning'] = BBCode::toPlaintext($content_warning);
			}
		}

		// Store tags from the body if this hadn't been handled previously in the protocol classes
		if (!Tag::existsForPost($item['uri-id'])) {
			Tag::storeFromBody($item['uri-id'], $item['body']);
		}

		if (!empty($item['audience'])) {
			DI::logger()->debug('Store group audience', ['uri-id' => $item['uri-id'], 'audience' => $item['audience']]);
			Tag::store($item['uri-id'], Tag::AUDIENCE, $item['audience'], $item['audience']);
		}

		if (in_array($item['gravity'], [self::GRAVITY_PARENT, self::GRAVITY_COMMENT]) && (!isset($item['sensitive']) || is_null($item['sensitive']))) {
			$item['sensitive'] = Tag::existsTagForPost($item['uri-id'], 'nsfw');
		}

		$item['language'] = self::getLanguage($item);

		$inserted = Post::insert($item['uri-id'], $item);

		if ($item['gravity'] == self::GRAVITY_PARENT) {
			if (!Post\Thread::insert($item['uri-id'], $item) && !Post\Thread::exists($item['uri-id'])) {
				DI::logger()->error('Post-Thread entry was not inserted', ['uri-id' => $item['uri-id']]);
			}
		}

		if (isset($item['quote-uri-id'])) {
			Post\Quote::insert($item['uri-id'], $item);
		}

		// The content of activities normally doesn't matter - except for emoji activities
		if (in_array($item['gravity'], [self::GRAVITY_PARENT, self::GRAVITY_COMMENT]) || in_array($item['verb'], [Activity::LIKE, Activity::DISLIKE, Activity::EMOJIREACT]) && EmojiReaction::isReaction((string) $item['body'])) {
			if (!Post\Content::exists($item['uri-id']) && !Post\Content::insert($item['uri-id'], $item)) {
				DI::logger()->error('Post-Content entry was not inserted', ['uri-id' => $item['uri-id']]);
			}
		}

		$item['parent'] = $parent_id;

		// Create Diaspora signature
		if ($item['origin'] && empty($item['diaspora_signed_text']) && ($item['gravity'] != self::GRAVITY_PARENT)) {
			$signed = Diaspora::createCommentSignature($item);
			if (!empty($signed)) {
				$item['diaspora_signed_text'] = json_encode($signed);
			}
		}

		if (!empty($item['diaspora_signed_text'])) {
			DBA::replace('diaspora-interaction', ['uri-id' => $item['uri-id'], 'interaction' => $item['diaspora_signed_text']]);
		}

		// Attached file links
		if (!empty($item['file'])) {
			Post\Category::storeTextByURIId($item['uri-id'], $item['uid'], $item['file']);
		}

		// Delivery relevant data
		$delivery_data = Post\DeliveryData::extractFields($item);

		if (!empty($item['origin']) || !empty($item['wall']) || !empty($delivery_data['postopts']) || !empty($delivery_data['inform'])) {
			Post\DeliveryData::insert($item['uri-id'], $delivery_data);
		}

		$condition = ['uri-id' => $item['uri-id'], 'uid' => $item['uid']];
		if (Post::exists($condition)) {
			DI::logger()->notice('Item is already inserted - aborting', $condition);
			return 0;
		}

		if (!isset($item['restrictions']) || is_null($item['restrictions'])) {
			$item['restrictions'] = Processor::getRestrictions($item['uri-id'], $item['author-id'], $item['uid']);
		}

		$post_user_id = Post\User::insert($item['uri-id'], $item['uid'], $item);
		if (!$post_user_id) {
			DI::logger()->notice('Post-User is already inserted - aborting', ['uid' => $item['uid'], 'uri-id' => $item['uri-id']]);
			return 0;
		}

		if ($item['gravity'] == self::GRAVITY_PARENT) {
			$item['post-user-id'] = $post_user_id;
			if (!Post\ThreadUser::insert($item['uri-id'], $item['uid'], $item)) {
				DI::logger()->error('Post-Thread-User entry was not inserted', ['uri-id' => $item['uri-id'], 'uid' => $item['uid'], 'network' => $item['network'], 'post-user-id' => $post_user_id, 'error' => DBA::errorNo() . ': ' . DBA::errorMessage()]);
			}
		}

		DI::logger()->notice('created item', ['post-id' => $post_user_id, 'uid' => $item['uid'], 'network' => $item['network'], 'uri-id' => $item['uri-id'], 'guid' => $item['guid']]);

		return self::handleCreatedItem($orig_item, $post_user_id, $uid, $notify, $copy_permissions, $parent_origin, $priority, $notify_type, $inserted, $source);
	}

	/**
	 * Store event data from item body if present
	 *
	 * @param array $item The item array containing potential event data
	 * @return array The item array with event data
	 * @throws \Exception
	 */
	private static function storeEvent(array $item): array
	{
		if (!empty($item['event-id'])) {
			return $item;
		}

		if (array_key_exists('event-id', $item)) {
			unset($item['event-id']);
		}

		$ev = Event::fromBBCode($item['body']);
		if ((!empty($ev['desc']) || !empty($ev['summary'])) && !empty($ev['start'])) {
			DI::logger()->info('Event found.');
			$ev['cid']       = $item['contact-id'];
			$ev['uid']       = $item['uid'];
			$ev['uri']       = $item['uri'];
			$ev['edited']    = $item['edited'];
			$ev['private']   = $item['private'];
			$ev['guid']      = $item['guid'];
			$ev['plink']     = $item['plink'];
			$ev['network']   = $item['network'];
			$ev['protocol']  = $item['protocol']  ?? Conversation::PARCEL_UNKNOWN;
			$ev['direction'] = $item['direction'] ?? Conversation::UNKNOWN;
			$ev['source']    = $item['source']    ?? '';

			$event = DBA::selectFirst('event', ['id'], ['uri' => $item['uri'], 'uid' => $item['uid']]);
			if (DBA::isResult($event)) {
				$ev['id'] = $event['id'];
			}

			$event_id = Event::store($ev);
			$item     = Event::getItemArrayForImportedId($event_id, $item);

			DI::logger()->info('Event was stored', ['id' => $event_id]);
		}
		return $item;
	}

	private static function handleCreatedItem(array $orig_item, int $post_user_id, int $uid, int $notify, bool $copy_permissions, $parent_origin, int $priority, string $notify_type, bool $inserted, $source): int
	{
		$posted_item = Post::selectFirst(array_merge(self::ITEM_FIELDLIST, ['author-contact-type']), ['post-user-id' => $post_user_id]);
		if (!DBA::isResult($posted_item)) {
			// On failure store the data into a spool file so that the "SpoolPost" worker can try again later.
			DI::logger()->warning('Could not store item. it will be spooled', ['id' => $post_user_id]);
			self::spool($orig_item);
			return 0;
		}

		DI::logger()->debug('Handle created item', ['id' => $post_user_id, 'uri-id' => $posted_item['uri-id'], 'uid' => $posted_item['uid']]);

		if ($posted_item['origin'] && $posted_item['gravity'] === self::GRAVITY_PARENT) {
			$posts = (int) (DI::keyValue()->get('nodeinfo_local_posts') ?? 0);
			DI::keyValue()->set('nodeinfo_local_posts', $posts + 1);
		} elseif ($posted_item['origin'] && $posted_item['gravity'] == self::GRAVITY_COMMENT) {
			$comments = (int) (DI::keyValue()->get('nodeinfo_local_comments') ?? 0);
			DI::keyValue()->set('nodeinfo_local_comments', $comments + 1);
		}

		Post\Origin::insert($posted_item);

		// update the commented timestamp on the parent
		if (DI::config()->get('system', 'like_no_comment')) {
			// Update when it is a comment
			$update_commented = in_array($posted_item['gravity'], [self::GRAVITY_PARENT, self::GRAVITY_COMMENT]);
		} else {
			// Update when it isn't a follow or tag verb
			$update_commented = !in_array($posted_item['verb'], [Activity::FOLLOW, Activity::TAG]);
		}

		if ($update_commented) {
			$fields = ['commented' => $posted_item['received'], 'changed' => $posted_item['received']];
			DBA::update('channel-post', ['commented' => $posted_item['received']], ['uri-id' => $posted_item['parent-uri-id']]);
		} else {
			$fields = ['changed' => $posted_item['received']];
		}

		Post::update($fields, ['uri-id' => $posted_item['parent-uri-id'], 'uid' => $posted_item['uid']]);

		// In that function we check if this is a group post. Additionally we delete the item under certain circumstances
		if (self::tagDeliver($posted_item['uid'], $post_user_id)) {
			// Get the user information for the logging
			$user = User::getById($uid);

			DI::logger()->notice('Item had been deleted', ['id' => $post_user_id, 'user' => $uid, 'account-type' => $user['account-type']]);
			return 0;
		}

		if ($notify) {
			DI::contentItem()->postProcessPost($posted_item);
			if ($copy_permissions && ($posted_item['thr-parent-id'] != $posted_item['uri-id']) && ($posted_item['private'] == self::PRIVATE)) {
				DI::contentItem()->copyPermissions($posted_item['thr-parent-id'], $posted_item['uri-id'], $posted_item['parent-uri-id']);
			}
		} else {
			$eventDispatcher = DI::eventDispatcher();

			$posted_item = $eventDispatcher->dispatch(
				new ArrayFilterEvent(ArrayFilterEvent::INSERT_POST_REMOTE_END, $posted_item),
			)->getArray();
		}

		if ($posted_item['gravity'] === self::GRAVITY_PARENT) {
			self::addShadow($post_user_id);
		} else {
			self::addShadowPost($post_user_id);
		}

		self::updateContact($posted_item);

		Post\UserNotification::setNotification($posted_item['uri-id'], $posted_item['uid']);

		// Distribute items to users who subscribed to their tags
		self::distributeByTags($posted_item);

		// Automatically reshare the item if the "remote_self" option is selected
		self::autoReshare($posted_item);

		$transmit = $notify || ($posted_item['visible'] && ($parent_origin || $posted_item['origin']));

		if ($transmit) {
			if ($posted_item['uid'] && Contact\User::isBlocked($posted_item['author-id'], $posted_item['uid'])) {
				DI::logger()->info('Message from blocked author will not be relayed', ['item' => $posted_item['id'], 'uri' => $posted_item['uri'], 'cid' => $posted_item['author-id']]);
				$transmit = false;
			}
			if ($transmit && $posted_item['uid'] && Contact\User::isBlocked($posted_item['owner-id'], $posted_item['uid'])) {
				DI::logger()->info('Message from blocked owner will not be relayed', ['item' => $posted_item['id'], 'uri' => $posted_item['uri'], 'cid' => $posted_item['owner-id']]);
				$transmit = false;
			}
			if ($transmit && !empty($posted_item['causer-id']) && $posted_item['uid'] && Contact\User::isBlocked($posted_item['causer-id'], $posted_item['uid'])) {
				DI::logger()->info('Message from blocked causer will not be relayed', ['item' => $posted_item['id'], 'uri' => $posted_item['uri'], 'cid' => $posted_item['causer-id']]);
				$transmit = false;
			}

			// Don't relay participation messages
			if (($posted_item['verb'] == Activity::FOLLOW)
				&& (!$posted_item['origin'] || ($posted_item['author-id'] != Contact::getPublicIdByUserId($uid)))
			) {
				DI::logger()->info('Participation messages will not be relayed', ['item' => $posted_item['id'], 'uri' => $posted_item['uri'], 'verb' => $posted_item['verb']]);
				$transmit = false;
			}
		}

		if (!empty($source) && ($transmit || DI::config()->get('debug', 'store_source'))) {
			Post\Activity::insert($posted_item['uri-id'], $source);
		}

		if ($transmit) {
			ActivityPub\Transmitter::storeReceiversForItem($posted_item);

			Worker::add(['priority' => $priority, 'dont_fork' => true], 'Notifier', $notify_type, (int) $posted_item['uri-id'], (int) $posted_item['uid']);
		}

		if ($inserted) {
			if ($posted_item['gravity'] === self::GRAVITY_PARENT) {
				$posts = (int) (DI::keyValue()->get('nodeinfo_total_posts') ?? 0);
				DI::keyValue()->set('nodeinfo_total_posts', $posts + 1);
			} elseif ($posted_item['gravity'] == self::GRAVITY_COMMENT) {
				$comments = (int) (DI::keyValue()->get('nodeinfo_total_comments') ?? 0);
				DI::keyValue()->set('nodeinfo_total_comments', $comments + 1);
			}

			// Fill the cache with the rendered content.
			if (in_array($posted_item['gravity'], [self::GRAVITY_PARENT, self::GRAVITY_COMMENT])) {
				self::updateDisplayCache($posted_item['uri-id']);
				self::updateApiCache($posted_item);
			}

			if (in_array($posted_item['gravity'], [self::GRAVITY_ACTIVITY, self::GRAVITY_COMMENT])) {
				Post\Counts::update($posted_item['thr-parent-id'], $posted_item['parent-uri-id'], $posted_item['vid'], $posted_item['verb'], $posted_item['body']);
			}

			$engagement_uri_id = Post\Engagement::storeFromItem($posted_item);

			if (in_array($posted_item['gravity'], [self::GRAVITY_PARENT, self::GRAVITY_COMMENT])) {
				Post\SearchIndex::insert($posted_item['uri-id'], $posted_item['created']);
			} elseif ($posted_item['verb'] == Activity::ANNOUNCE) {
				Post\SearchIndex::update($posted_item['thr-parent-id']);
			}

			if (($posted_item['gravity'] == self::GRAVITY_ACTIVITY) && ($posted_item['verb'] == Activity::ANNOUNCE) && ($posted_item['parent-uri-id'] == $posted_item['thr-parent-id'])) {
				self::reshareChannelPost($posted_item['thr-parent-id'], $posted_item['author-id']);
			} elseif ($engagement_uri_id) {
				self::reshareChannelPost($engagement_uri_id);
			}

			if ($posted_item['origin'] && in_array($posted_item['verb'], [Activity::LIKE, Activity::DISLIKE, Activity::ATTEND, Activity::ATTENDNO, Activity::ATTENDMAYBE, Activity::ANNOUNCE, Activity::POST])) {
				DI::contentItem()->setViewed($posted_item['thr-parent-id'], $posted_item['uid']);
			}
		}

		// Technical activities like "view" don't change anything for the channels
		if ($posted_item['uid'] !== 0
			&& ($posted_item['origin'] || !in_array($posted_item['network'], Protocol::FEDERATED))
			&& !in_array($posted_item['verb'], Activity::TECHNICAL_ACTIVITIES)
		) {
			self::addPostToChannel($posted_item['uri-id'], $posted_item['uid']);
		}

		return $post_user_id;
	}

	/**
	 * Adds a post to the channel
	 *
	 * @param int  $uri_id The URI ID of the post
	 * @param int  $uid    The user ID
	 * @return void
	 */
	public static function addPostToChannel(int $uri_id, int $uid): void
	{
		if (!DI::config()->get('system', 'channel_cache') && !DI::config()->get('system', 'system_channel_cache')) {
			return;
		}

		$item = Post::selectFirst(['parent-uri-id', 'thr-parent-id', 'private', 'gravity', 'verb', 'author-id', 'network', 'origin'], ['uri-id' => $uri_id, 'uid' => $uid]);
		if (!isset($item['parent-uri-id'])) {
			return;
		}

		$engagement = DBA::selectFirst('post-engagement', [], ['uri-id' => $item['parent-uri-id']]);
		if (!isset($engagement['uri-id'])) {
			return;
		}

		DI::logger()->debug('Post accepted for channels', ['uri-id' => $uri_id, 'uid' => $uid, 'network' => $item['network']]);

		if (($item['gravity'] === self::GRAVITY_ACTIVITY) && ($item['verb'] === Activity::ANNOUNCE) && ($item['parent-uri-id'] === $item['thr-parent-id'])) {
			DI::ChannelPost()->add($engagement, self::GRAVITY_PARENT, $uid, $item['author-id']);
			DI::SystemChannelPost()->add($engagement, self::GRAVITY_PARENT, $uid, $item['network']);
		} else {
			if ($item['origin']) {
				DI::ChannelPost()->add($engagement, $item['gravity'], $uid, $item['author-id']);
			} else {
				DI::ChannelPost()->add($engagement, $item['gravity'], $uid);
			}
			DI::SystemChannelPost()->add($engagement, $item['gravity'], $uid, $item['network']);
		}
	}

	private static function reshareChannelPost(int $uri_id, int $reshare_id = 0)
	{
		if (!DI::config()->get('system', 'allow_relay_channels')) {
			return;
		}

		$item = Post::selectFirst(['id', 'private', 'network', 'language', 'owner-id'], ['uri-id' => $uri_id, 'uid' => 0]);
		if (empty($item['id'])) {
			DI::logger()->debug('Post not found', ['uri-id' => $uri_id]);
			return;
		}

		if (($item['private'] != self::PUBLIC) || !in_array($item['network'], [Protocol::ACTIVITYPUB, Protocol::DFRN])) {
			DI::logger()->debug('Not a public post or no AP or DFRN post', ['uri-id' => $uri_id]);
			return;
		}

		$engagement = DBA::selectFirst('post-engagement', ['searchtext', 'media-type'], ['uri-id' => $uri_id]);
		if (empty($engagement['searchtext'])) {
			DI::logger()->debug('No engagement found', ['uri-id' => $uri_id]);
			return;
		}

		$language = !empty($item['language']) ? array_key_first(json_decode((string) $item['language'], true)) : '';
		$tags     = array_column(Tag::getByURIId($uri_id, [Tag::HASHTAG]), 'name');

		DI::logger()->debug('Prepare check', ['uri-id' => $uri_id, 'language' => $language, 'tags' => $tags, 'searchtext' => $engagement['searchtext'], 'media_type' => $engagement['media-type'], 'owner' => $item['owner-id'], 'reshare' => $reshare_id]);

		$count = 0;
		foreach (DI::userDefinedChannel()->getMatchingChannelUsers($engagement['searchtext'], $language, $tags, $engagement['media-type'], $item['owner-id'], $reshare_id) as $uid) {
			$condition = [
				'verb'      => Activity::ANNOUNCE, 'deleted' => false, 'gravity' => self::GRAVITY_ACTIVITY,
				'author-id' => Contact::getPublicIdByUserId($uid), 'uid' => $uid, 'thr-parent-id' => $uri_id,
			];
			if (!Post::exists($condition)) {
				DI::logger()->debug('Reshare post', ['uid' => $uid, 'uri-id' => $uri_id]);
				$allow_cid = '';
				$allow_gid = '<' . Circle::FOLLOWERS . '>';
				$deny_cid  = '';
				$deny_gid  = '';
				self::performActivity($item['id'], 'announce', $uid, $allow_cid, $allow_gid, $deny_cid, $deny_gid);
			} else {
				DI::logger()->debug('Reshare already exists', ['uid' => $uid, 'uri-id' => $uri_id]);
			}
			$count++;
		}

		DI::logger()->debug('Check done', ['uri-id' => $uri_id, 'count' => $count]);
	}

	/**
	 * Fetch the post reason for a given item array
	 *
	 * @param array $item
	 *
	 * @return integer
	 */
	public static function getPostReason(array $item): int
	{
		$actor = ($item['gravity'] == self::GRAVITY_PARENT) ? $item['owner-id'] : $item['author-id'];
		if (empty($item['origin']) && ($item['uid'] != 0) && Contact::isSharing($actor, $item['uid'])) {
			return self::PR_FOLLOWER;
		}

		if (!empty($item['origin']) && empty($item['post-reason'])) {
			return self::PR_LOCAL;
		}

		return $item['post-reason'] ?? self::PR_NONE;
	}

	/**
	 * Update the display cache
	 *
	 * @param integer $uri_id
	 * @return void
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function updateDisplayCache(int $uri_id)
	{
		$item = Post::selectFirst(self::DISPLAY_FIELDLIST, ['uri-id' => $uri_id]);
		if (!$item) {
			return;
		}

		self::prepareBody($item, false, false, true);
	}

	/**
	 * Fill the cache with the content as it is rendered for the API
	 *
	 * @param array $item Item array with the fields "uri-id" and "uid"
	 * @return void
	 */
	private static function updateApiCache(array $item): void
	{
		// The API renders the same fields as it fetches them here, otherwise the cached entry would never be used.
		$content = Post::selectFirst(['body', 'raw-body'], ['uri-id' => $item['uri-id'], 'uid' => $item['uid']]);
		if (!$content) {
			return;
		}

		$renderedContent = DI::renderedContent();

		$renderedContent->convert($item['uri-id'], $content['body'], BBCode::EXTERNAL);
		$renderedContent->convert($item['uri-id'], BBCode::setMentionsToNicknames($content['raw-body'] ?? $content['body']), BBCode::MASTODON_API);
	}

	/**
	 * Change the owner of a parent item if it had been shared by a group
	 *
	 * (public) group posts in the new format consist of the regular post by the author
	 * followed by an announce message sent from the group account.
	 * Changing the owner helps in grouping group posts.
	 *
	 * @param array $item
	 * @return void
	 */
	private static function setOwnerforResharedItem(array $item)
	{
		if ($item['uid'] == 0) {
			return;
		}

		$parent = Post::selectFirst(
			['id', 'causer-id', 'owner-id', 'author-id', 'author-link', 'origin', 'post-reason'],
			['uri-id' => $item['thr-parent-id'], 'uid' => $item['uid']],
		);
		if (!DBA::isResult($parent)) {
			DI::logger()->error('Parent not found', ['uri-id' => $item['thr-parent-id'], 'uid' => $item['uid']]);
			return;
		}

		$author = Contact::selectFirst(['url', 'contact-type', 'network'], ['id' => $item['author-id']]);
		if (!DBA::isResult($author)) {
			DI::logger()->error('Author not found', ['id' => $item['author-id']]);
			return;
		}

		$self_contact = Contact::selectFirst(['id'], ['uid' => $item['uid'], 'self' => true]);
		$self         = !empty($self_contact) ? $self_contact['id'] : 0;

		$cid = Contact::getIdForURL($author['url'], $item['uid']);
		if (empty($cid) || (!Contact::isSharing($cid, $item['uid']) && ($cid != $self))) {
			DI::logger()->info('The resharer is not a following contact: quit', ['resharer' => $author['url'], 'uid' => $item['uid'], 'cid' => $cid]);
			return;
		}

		if ($author['contact-type'] != Contact::TYPE_COMMUNITY) {
			if ($parent['post-reason'] == self::PR_ANNOUNCEMENT) {
				DI::logger()->info('The parent is already marked as announced: quit', ['causer' => $parent['causer-id'], 'owner' => $parent['owner-id'], 'author' => $parent['author-id'], 'uid' => $item['uid']]);
				return;
			}

			if (Contact::isSharing($parent['owner-id'], $item['uid'])) {
				DI::logger()->info('The resharer is no group: quit', ['resharer' => $item['author-id'], 'owner' => $parent['owner-id'], 'author' => $parent['author-id'], 'uid' => $item['uid']]);
				return;
			}
		}

		self::update(['post-reason' => self::PR_ANNOUNCEMENT, 'causer-id' => $item['author-id']], ['id' => $parent['id']]);
		DI::logger()->info('Set announcement post-reason', ['uri-id' => $item['uri-id'], 'thr-parent-id' => $item['thr-parent-id'], 'uid' => $item['uid']]);
	}

	/**
	 * Distribute the given item to users who subscribed to their tags
	 *
	 * @param array $item     Processed item
	 */
	private static function distributeByTags(array $item)
	{
		if (($item['uid'] != 0) || ($item['gravity'] != self::GRAVITY_PARENT) || !in_array($item['network'], Protocol::FEDERATED)) {
			return;
		}

		$languages = $item['language'] ? json_decode((string) $item['language'], true) : [];
		$quality   = DI::config()->get('system', 'relay_language_quality');

		foreach (Tag::getUIDListByURIId($item['uri-id']) as $uid => $tags) {
			if (!empty($languages)) {
				$keep           = false;
				$user_languages = User::getWantedLanguages($uid);
				foreach ($user_languages as $language) {
					if (in_array($language, array_keys($languages)) && $languages[$language] > $quality) {
						DI::logger()->debug('Wanted language found', ['uid' => $uid, 'language' => $language, 'quality' => $languages[$language], 'limit' => $quality]);
						$keep = true;
					}
				}
				if ($keep) {
					DI::logger()->debug('Wanted languages found', ['uid' => $uid, 'user-languages' => $user_languages, 'item-languages' => $languages]);
				} else {
					DI::logger()->debug('No wanted languages found', ['uid' => $uid, 'user-languages' => $user_languages, 'item-languages' => $languages]);
					continue;
				}
			}

			$stored = self::storeForUserByUriId($item['uri-id'], $uid, ['post-reason' => self::PR_TAG]);
			DI::logger()->info('Stored item for users', ['uri-id' => $item['uri-id'], 'uid' => $uid, 'stored' => $stored]);
			foreach ($tags as $tag) {
				$stored = Category::storeFileByURIId($item['uri-id'], $uid, Category::SUBCRIPTION, $tag);
				DI::logger()->debug('Stored tag subscription for user', ['uri-id' => $item['uri-id'], 'uid' => $uid, $tag, 'stored' => $stored]);
			}
		}
	}

	/**
	 * Distributes public items to the receivers
	 *
	 * @param integer $itemid      Item ID that should be added
	 * @param string  $signed_text Original text (for Diaspora signatures), JSON encoded.
	 * @throws \Exception
	 */
	public static function distribute(int $itemid, string $signed_text = '')
	{
		$condition = ["`id` IN (SELECT `parent` FROM `post-user-view` WHERE `id` = ?)", $itemid];
		$parent    = Post::selectFirst(['owner-id'], $condition);
		if (!DBA::isResult($parent)) {
			DI::logger()->warning('Item not found', ['condition' => $condition]);
			return;
		}

		// Only distribute public items from native networks
		$condition = [
			'id'      => $itemid, 'uid' => 0,
			'network' => array_merge(Protocol::FEDERATED, ['']),
			'visible' => true, 'deleted' => false, 'private' => [self::PUBLIC, self::UNLISTED],
		];
		$item = Post::selectFirst(array_merge(self::ITEM_FIELDLIST, ['protocol']), $condition);
		if (!DBA::isResult($item)) {
			DI::logger()->warning('Item not found', ['condition' => $condition]);
			return;
		}

		$origin = $item['origin'];

		$users = [];

		/// @todo add a field "pcid" in the contact table that refers to the public contact id.
		$owner = DBA::selectFirst('contact', ['url', 'nurl', 'alias'], ['id' => $parent['owner-id']]);
		if (!DBA::isResult($owner)) {
			return;
		}

		$condition = ['nurl' => $owner['nurl'], 'rel' => [Contact::SHARING, Contact::FRIEND]];
		$contacts  = DBA::select('contact', ['uid'], $condition);
		while ($contact = DBA::fetch($contacts)) {
			if ($contact['uid'] == 0) {
				continue;
			}

			$users[$contact['uid']] = $contact['uid'];
		}
		DBA::close($contacts);

		$condition = ['alias' => $owner['url'], 'rel' => [Contact::SHARING, Contact::FRIEND]];
		$contacts  = DBA::select('contact', ['uid'], $condition);
		while ($contact = DBA::fetch($contacts)) {
			if ($contact['uid'] == 0) {
				continue;
			}

			$users[$contact['uid']] = $contact['uid'];
		}
		DBA::close($contacts);

		if (!empty($owner['alias'])) {
			$condition = ['nurl' => Strings::normaliseLink($owner['alias']), 'rel' => [Contact::SHARING, Contact::FRIEND]];
			$contacts  = DBA::select('contact', ['uid'], $condition);
			while ($contact = DBA::fetch($contacts)) {
				if ($contact['uid'] == 0) {
					continue;
				}

				$users[$contact['uid']] = $contact['uid'];
			}
			DBA::close($contacts);
		}

		$origin_uid = 0;

		if ($item['uri-id'] != $item['parent-uri-id']) {
			$parents = Post::select(['uid', 'origin'], ["`uri-id` = ? AND `uid` != 0", $item['parent-uri-id']]);
			while ($parent = Post::fetch($parents)) {
				$users[$parent['uid']] = $parent['uid'];
				if ($parent['origin'] && !$origin) {
					$origin_uid = $parent['uid'];
				}
			}
			DBA::close($parents);
		}

		foreach ($users as $uid) {
			if ($origin_uid == $uid) {
				$item['diaspora_signed_text'] = $signed_text;
			}
			$item['post-reason'] = self::PR_DISTRIBUTE;
			self::storeForUser($item, $uid);
		}
	}

	/**
	 * Store a public item defined by their URI-ID for the given users
	 *
	 * @param integer $uri_id     URI-ID of the given item
	 * @param integer $uid        The user that will receive the item entry
	 * @param array   $fields     Additional fields to be stored
	 * @param integer $source_uid User id of the source post
	 * @return integer stored item id
	 */
	public static function storeForUserByUriId(int $uri_id, int $uid, array $fields = [], int $source_uid = 0): int
	{
		if ($uid == $source_uid) {
			DI::logger()->warning('target UID must not be be equal to the source UID', ['uri-id' => $uri_id, 'uid' => $uid]);
			return 0;
		}

		$item = Post::selectFirst(array_merge(self::ITEM_FIELDLIST, ['protocol']), ['uri-id' => $uri_id, 'uid' => $source_uid]);
		if (!DBA::isResult($item)) {
			DI::logger()->warning('Item could not be fetched', ['uri-id' => $uri_id, 'uid' => $source_uid]);
			return 0;
		}

		if (($uid != 0) && ($item['gravity'] == self::GRAVITY_PARENT)) {
			$owner = User::getOwnerDataById($uid);
			if (($owner['contact-type'] == User::ACCOUNT_TYPE_COMMUNITY) && !Tag::isMentioned($uri_id, $owner['url'])) {
				DI::logger()->info('Target user is a group but is not mentioned here, thread will not be stored', ['uid' => $uid, 'uri-id' => $uri_id]);
				return 0;
			}
		}

		if (($source_uid == 0) && (($item['private'] == self::PRIVATE) || !in_array($item['network'], array_merge(Protocol::FEDERATED, [Protocol::ATPROTO])))) {
			DI::logger()->notice('Item is private or not from a federated network. It will not be stored for the user.', ['uri-id' => $uri_id, 'uid' => $uid, 'private' => $item['private'], 'network' => $item['network']]);
			return 0;
		}

		$item['post-reason'] = self::PR_STORED;

		$item = array_merge($item, $fields);

		if (($uid != 0) && Contact::isSharing(($item['gravity'] == Item::GRAVITY_PARENT) ? $item['owner-id'] : $item['author-id'], $uid)) {
			$item['post-reason'] = self::PR_FOLLOWER;
		}

		$is_reshare = ($item['gravity'] == self::GRAVITY_ACTIVITY) && ($item['verb'] == Activity::ANNOUNCE);

		if (($uid != 0) && (($item['gravity'] == self::GRAVITY_PARENT) || $is_reshare)
			&& DI::pConfig()->get($uid, 'system', 'accept_only_sharer') == self::COMPLETION_NONE
			&& !in_array($item['post-reason'], [self::PR_FOLLOWER, self::PR_TAG, self::PR_TO, self::PR_CC, self::PR_ACTIVITY, self::PR_AUDIENCE])
		) {
			DI::logger()->info('Contact is not a follower, thread will not be stored', ['author' => $item['author-link'], 'uid' => $uid, 'uri-id' => $uri_id, 'post-reason' => $item['post-reason']]);
			return 0;
		}

		$causer = $item['causer-id'] ?: $item['author-id'];

		if (($uri_id != $item['parent-uri-id']) && ($item['gravity'] == self::GRAVITY_COMMENT) && !Post::exists(['uri-id' => $item['parent-uri-id'], 'uid' => $uid])) {
			if (!self::fetchParent($item['parent-uri-id'], $uid, $causer)) {
				DI::logger()->info('Parent post had not been added', ['uri-id' => $item['parent-uri-id'], 'uid' => $uid, 'causer' => $causer]);
				return 0;
			}
			DI::logger()->info('Fetched parent post', ['uri-id' => $item['parent-uri-id'], 'uid' => $uid, 'causer' => $causer]);
		} elseif (($uri_id != $item['thr-parent-id']) && $is_reshare && !Post::exists(['uri-id' => $item['thr-parent-id'], 'uid' => $uid])) {
			if (!self::fetchParent($item['thr-parent-id'], $uid, $causer)) {
				DI::logger()->info('Thread parent had not been added', ['uri-id' => $item['thr-parent-id'], 'uid' => $uid, 'causer' => $causer]);
				return 0;
			}
			DI::logger()->info('Fetched thread parent', ['uri-id' => $item['thr-parent-id'], 'uid' => $uid, 'causer' => $causer]);
		}

		$stored = self::storeForUser($item, $uid);
		DI::logger()->info('Item stored for user', ['uri-id' => $item['uri-id'], 'uid' => $uid, 'causer' => $causer, 'source-uid' => $source_uid, 'stored' => $stored]);
		return $stored;
	}

	/**
	 * Fetch the parent with the given uri-id
	 *
	 * @param integer $uri_id
	 * @param integer $uid
	 * @param integer $causer
	 *
	 * @return integer
	 */
	private static function fetchParent(int $uri_id, int $uid, int $causer): int
	{
		// Fetch the origin user for the post
		$origin_uid = self::GetOriginUidForUriId($uri_id, $uid);
		if (is_null($origin_uid)) {
			DI::logger()->info('Origin item was not found', ['uid' => $uid, 'uri-id' => $uri_id]);
			return 0;
		}

		return self::storeForUserByUriId($uri_id, $uid, ['causer-id' => $causer, 'post-reason' => self::PR_FETCHED], $origin_uid);
	}

	/**
	 * Returns the origin uid of a post if the given user is allowed to see it.
	 *
	 * @param int $uriid
	 * @param int $uid
	 * @return int|null
	 */
	private static function GetOriginUidForUriId(int $uriid, int $uid)
	{
		if (Post::exists(['uri-id' => $uriid, 'uid' => $uid])) {
			return $uid;
		}

		$post = Post::selectFirst(['uid', 'allow_cid', 'allow_gid', 'deny_cid', 'deny_gid', 'private'], ['uri-id' => $uriid, 'origin' => true]);
		if (!empty($post)) {
			if (in_array($post['private'], [Item::PUBLIC, Item::UNLISTED])) {
				return $post['uid'];
			}

			$pcid = Contact::getPublicIdByUserId($uid);
			if (empty($pcid)) {
				return null;
			}

			foreach (Item::enumeratePermissions($post, true) as $receiver) {
				if ($receiver == $pcid) {
					return $post['uid'];
				}
			}

			return null;
		}

		if (Post::exists(['uri-id' => $uriid, 'uid' => 0])) {
			return 0;
		}

		// When the post belongs to a a group then all group users are allowed to access it
		foreach (Tag::getByURIId($uriid, [Tag::MENTION, Tag::EXCLUSIVE_MENTION]) as $tag) {
			if (DBA::exists('contact', ['uid' => $uid, 'nurl' => Strings::normaliseLink($tag['url']), 'contact-type' => Contact::TYPE_COMMUNITY])) {
				$target_uid = User::getIdForURL($tag['url']);
				if (!empty($target_uid)) {
					return $target_uid;
				}
			}
		}

		return null;
	}

	/**
	 * Store a public item array for the given users
	 *
	 * @param array   $item   The item entry that will be stored
	 * @param integer $uid    The user that will receive the item entry
	 * @return integer stored item id
	 * @throws \Exception
	 */
	private static function storeForUser(array $item, int $uid): int
	{
		$post = Post::selectFirst(['id'], ['uri-id' => $item['uri-id'], 'uid' => $uid]);
		if (!empty($post['id'])) {
			if (!empty($item['event-id'])) {
				$event_post = Post::selectFirst(['event-id'], ['uri-id' => $item['uri-id'], 'uid' => $uid]);
				if (!empty($event_post['event-id'])) {
					$event = DBA::selectFirst('event', ['edited', 'start', 'finish', 'summary', 'desc', 'location', 'nofinish'], ['id' => $item['event-id']]);
					if (!empty($event)) {
						// We aren't using "Event::store" here, since we don't want to trigger any further action
						$ret = DBA::update('event', $event, ['id' => $event_post['event-id']]);
						DI::logger()->info('Event updated', ['uid' => $uid, 'source-event' => $item['event-id'], 'target-event' => $event_post['event-id'], 'ret' => $ret]);
					}
				}
			}
			DI::logger()->info('Item already exists', ['uri-id' => $item['uri-id'], 'uid' => $uid, 'id' => $post['id']]);
			return $post['id'];
		}

		// Data from the "post-user" table
		unset($item['id']);
		unset($item['mention']);
		unset($item['starred']);
		unset($item['unseen']);
		unset($item['psid']);
		unset($item['pinned']);
		unset($item['ignored']);
		unset($item['pubmail']);
		unset($item['event-id']);
		unset($item['hidden']);
		unset($item['notification-type']);

		// Data from the "post-delivery-data" table
		unset($item['postopts']);
		unset($item['inform']);

		$item['uid']    = $uid;
		$item['origin'] = 0;
		$item['wall']   = 0;

		$notify = false;
		if ($item['gravity'] == self::GRAVITY_PARENT) {
			$contact = DBA::selectFirst('contact', [], ['id' => $item['contact-id'], 'self' => false]);
			if (DBA::isResult($contact)) {
				$notify       = self::isRemoteSelf($contact, $item);
				$item['wall'] = (bool) $notify;
			}
		}

		$item['contact-id'] = self::contactId($item);
		$distributed        = self::insert($item, (int) $notify);

		if (!$distributed) {
			DI::logger()->info("Distributed item wasn't stored", ['uri-id' => $item['uri-id'], 'user' => $uid]);
		} else {
			DI::logger()->info('Distributed item was stored', ['uri-id' => $item['uri-id'], 'user' => $uid, 'stored' => $distributed]);
		}
		return $distributed;
	}

	/**
	 * Add a shadow entry for a given item id that is a thread starter
	 *
	 * We store every public item entry additionally with the user id "0".
	 * This is used for the community page and for the search.
	 * It is planned that in the future we will store public item entries only once.
	 *
	 * @param integer $itemid Item ID that should be added
	 * @throws \Exception
	 */
	private static function addShadow(int $itemid)
	{
		$fields    = ['uid', 'private', 'visible', 'deleted', 'network', 'uri-id'];
		$condition = ['id' => $itemid, 'gravity' => self::GRAVITY_PARENT];
		$item      = Post::selectFirst($fields, $condition);

		if (!DBA::isResult($item)) {
			return;
		}

		// is it already a copy?
		if (($itemid == 0) || ($item['uid'] == 0)) {
			return;
		}

		// Is it a visible public post?
		if (!$item["visible"] || $item["deleted"] || ($item["private"] == self::PRIVATE)) {
			return;
		}

		// is it an entry from a connector? Only add an entry for natively connected networks
		if (!in_array($item["network"], array_merge(Protocol::FEDERATED, ['']))) {
			return;
		}

		if (Post::exists(['uri-id' => $item['uri-id'], 'uid' => 0])) {
			return;
		}

		$item = Post::selectFirst(array_merge(self::ITEM_FIELDLIST, ['protocol']), ['id' => $itemid]);

		if (DBA::isResult($item)) {
			// Preparing public shadow (removing user specific data)
			$item['uid'] = 0;
			unset($item['id']);
			unset($item['parent']);
			unset($item['wall']);
			unset($item['mention']);
			unset($item['origin']);
			unset($item['starred']);
			unset($item['postopts']);
			unset($item['inform']);
			unset($item['post-reason']);
			if ($item['uri-id'] == $item['parent-uri-id']) {
				$item['contact-id'] = $item['owner-id'];
			} else {
				$item['contact-id'] = $item['author-id'];
			}

			$public_shadow = self::insert($item);

			DI::logger()->info('Stored public shadow', ['thread' => $itemid, 'id' => $public_shadow]);
		}
	}

	/**
	 * Add a shadow entry for a given item id that is a comment
	 *
	 * This function does the same like the function above - but for comments
	 *
	 * @param integer $itemid Item ID that should be added
	 * @throws \Exception
	 */
	private static function addShadowPost(int $itemid)
	{
		$item = Post::selectFirst(array_merge(self::ITEM_FIELDLIST, ['protocol']), ['id' => $itemid]);
		if (!DBA::isResult($item)) {
			return;
		}

		// Is it a toplevel post?
		if ($item['gravity'] == self::GRAVITY_PARENT) {
			self::addShadow($itemid);
			return;
		}

		// Is this a shadow entry?
		if ($item['uid'] == 0) {
			return;
		}

		// Is there a shadow parent?
		if (!Post::exists(['uri-id' => $item['parent-uri-id'], 'uid' => 0])) {
			return;
		}

		// Is there already a shadow entry?
		if (Post::exists(['uri-id' => $item['uri-id'], 'uid' => 0])) {
			return;
		}

		// Save "origin" and "parent" state
		$origin = $item['origin'];
		$parent = $item['parent'];

		// Preparing public shadow (removing user specific data)
		$item['uid'] = 0;
		unset($item['id']);
		unset($item['parent']);
		unset($item['wall']);
		unset($item['mention']);
		unset($item['origin']);
		unset($item['starred']);
		unset($item['postopts']);
		unset($item['inform']);
		unset($item['post-reason']);
		$item['contact-id'] = Contact::getIdForURL($item['author-link']);

		$public_shadow = self::insert($item);

		DI::logger()->info('Stored public shadow', ['uri-id' => $item['uri-id'], 'id' => $public_shadow]);

		// If this was a comment to a Diaspora post we don't get our comment back.
		// This means that we have to distribute the comment by ourselves.
		if ($origin && Post::exists(['id' => $parent, 'network' => Protocol::DIASPORA])) {
			self::distribute($public_shadow);
		}
	}

	/**
	 * Adds a language specification in a "language" element of given $arr.
	 * Expects "body" element to exist in $arr.
	 *
	 * @param array $item
	 * @return string detected language
	 */
	private static function getLanguage(array $item): ?string
	{
		if (!empty($item['language'])) {
			return $item['language'];
		}

		$transmitted = [];
		foreach ($item['transmitted-languages'] ?? [] as $language) {
			$transmitted[$language] = 0;
		}

		if (!in_array($item['gravity'], [self::GRAVITY_PARENT, self::GRAVITY_COMMENT])) {
			return !empty($transmitted) ? json_encode($transmitted) : null;
		}

		$content = trim(($item['title'] ?? '') . ' ' . ($item['content-warning'] ?? '') . ' ' . ($item['body'] ?? ''));

		if (empty($content) && !empty($item['quote-uri-id'])) {
			$quoted = Post::selectFirstPost(['language'], ['uri-id' => $item['quote-uri-id']]);
			if (!empty($quoted['language'])) {
				return $quoted['language'];
			}
		}

		$languages = DI::contentItem()->getLanguageArray($content, 3, $item['uri-id'], $item['author-id'], $transmitted);

		if (!empty($transmitted)) {
			$languages = array_merge($transmitted, $languages);
			arsort($languages);
		}

		return json_encode($languages);
	}

	/**
	 * Creates an unique guid out of a given uri.
	 * This function is used for messages outside the fediverse (Connector posts, feeds, Mails, ...)
	 * Posts that are created on this system are using System::createUUID.
	 * Received ActivityPub posts are using Processor::getGUIDByURL.
	 *
	 * @param string      $uri  uri of an item entry
	 * @param string|null $host hostname for the GUID prefix
	 * @return string Unique guid
	 * @throws \Exception
	 *
	 * @deprecated 2026.08 Use \Friendica\Post\UriGenerator::guidFromUri instead
	 */
	public static function guidFromUri(string $uri, ?string $host = null): string
	{
		return DI::postUriGenerator()->guidFromUri($uri, $host);
	}

	/**
	 * generate an unique URI
	 *
	 * @param string $guid An existing GUID (Otherwise it will be generated)
	 *
	 * @return string
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 *
	 * @deprecated 2026.08 Use \Friendica\Post\UriGenerator::newURI instead
	 */
	public static function newURI(string $guid = ''): string
	{
		@trigger_error('`' . __METHOD__ . '()` is deprecated since 2026.08, use \Friendica\Post\UriGenerator::newURI() instead.', E_USER_DEPRECATED);

		return DI::postUriGenerator()->newURI($guid);
	}

	/**
	 * Set "success_update" and "last-item" to the date of the last time we heard from this contact
	 *
	 * This can be used to filter for inactive contacts.
	 * Only do this for public postings to avoid privacy problems, since poco data is public.
	 * Don't set this value if it isn't from the owner (could be an author that we don't know)
	 *
	 * @param array $arr Contains the just posted item record
	 * @throws \Exception
	 */
	private static function updateContact(array $arr)
	{
		// Unarchive the author
		$contact = DBA::selectFirst('contact', [], ['id' => $arr["author-id"]]);
		if (DBA::isResult($contact)) {
			Contact::unmarkForArchival($contact);
		}

		// Unarchive the contact if it's not our own contact
		$contact = DBA::selectFirst('contact', [], ['id' => $arr["contact-id"], 'self' => false]);
		if (DBA::isResult($contact)) {
			Contact::unmarkForArchival($contact);
		}

		/// @todo On private posts we could obfuscate the date
		$update = ($arr['private'] != self::PRIVATE) || in_array($arr['network'], Protocol::FEDERATED);

		// Is it a group? Then we don't care about the rules from above
		if (!$update && in_array($arr["network"], [Protocol::ACTIVITYPUB, Protocol::DFRN]) && ($arr["parent-uri-id"] === $arr["uri-id"])) {
			if (DBA::exists('contact', ['id' => $arr['contact-id'], 'forum' => true])) {
				$update = true;
			}
		}

		if ($update) {
			// The "self" contact id is used (for example in the connectors) when the contact is unknown
			// So we have to ensure to only update the last item when it had been our own content,
			// or it had been done by a "regular" contact.
			// Our own content is a post or activity we created for a federated network, but not a technical activity like "view".
			$own_content = !empty($arr['origin'])
				&& in_array($arr['network'], Protocol::FEDERATED)
				&& !in_array($arr['verb'], Activity::TECHNICAL_ACTIVITIES);
			if ($own_content) {
				$condition = ['id' => $arr['contact-id']];
			} else {
				$condition = ['id' => $arr['contact-id'], 'self' => false];
			}
			Contact::update(['failed' => false, 'local-data' => true, 'success_update' => $arr['received'], 'last-item' => $arr['received']], $condition);
		}
		// Now do the same for the system wide contacts with uid=0
		if ($arr['private'] != self::PRIVATE) {
			Contact::update(
				['failed' => false, 'local-data' => true, 'success_update' => $arr['received'], 'last-item' => $arr['received']],
				['id' => $arr['owner-id']],
			);

			if ($arr['owner-id'] != $arr['author-id']) {
				Contact::update(
					['failed' => false, 'local-data' => true, 'success_update' => $arr['received'], 'last-item' => $arr['received']],
					['id' => $arr['author-id']],
				);
			}
		}
	}

	public static function setHashtags(string $body): string
	{
		$body = BBCode::performWithEscapedTags($body, ['noparse', 'pre', 'code', 'img'], function ($body) {
			$tags = BBCode::getTags($body);

			// No hashtags?
			if (!count($tags)) {
				return $body;
			}

			// This sorting is important when there are hashtags that are part of other hashtags
			// Otherwise there could be problems with hashtags like #test and #test2
			// Because of this we are sorting from the longest to the shortest tag.
			usort($tags, fn ($a, $b): int => strlen($b) <=> strlen($a));

			$URLSearchString = "^\[\]";

			// All hashtags should point to the home server if "local_tags" is activated
			if (DI::config()->get('system', 'local_tags')) {
				$body = preg_replace(
					"/#\[url\=([$URLSearchString]*)\](.*?)\[\/url\]/ism",
					"#[url=" . DI::baseUrl() . "/search?tag=$2]$2[/url]",
					(string) $body,
				);
			}

			// mask hashtags inside of url, bookmarks and attachments to avoid urls in urls
			$body = preg_replace_callback(
				"/\[url\=([$URLSearchString]*)\](.*?)\[\/url\]/ism",
				fn ($match): string => "[url=" . str_replace("#", "&num;", $match[1]) . "]" . str_replace("#", "&num;", $match[2]) . "[/url]",
				(string) $body,
			);

			$body = preg_replace_callback(
				"/\[bookmark\=([$URLSearchString]*)\](.*?)\[\/bookmark\]/ism",
				fn ($match): string => "[bookmark=" . str_replace("#", "&num;", $match[1]) . "]" . str_replace("#", "&num;", $match[2]) . "[/bookmark]",
				(string) $body,
			);

			$body = preg_replace_callback(
				"/\[attachment (.*?)\](.*?)\[\/attachment\]/ism",
				fn ($match): string => "[attachment " . str_replace("#", "&num;", $match[1]) . "]" . $match[2] . "[/attachment]",
				(string) $body,
			);

			// Repair recursive urls
			$body = preg_replace(
				"/&num;\[url\=([$URLSearchString]*)\](.*?)\[\/url\]/ism",
				"&num;$2",
				(string) $body,
			);

			foreach ($tags as $tag) {
				if ((!str_starts_with($tag, '#')) || strpos($tag, '[url=') || strlen($tag) < 2 || $tag[1] == '#') {
					continue;
				}

				$basetag = str_replace('_', ' ', substr($tag, 1));
				$newtag  = '#[url=' . DI::baseUrl() . '/search?tag=' . urlencode($basetag) . ']' . $basetag . '[/url]';

				$body = str_replace($tag, $newtag, $body);
			}

			// Convert back the masked hashtags
			$body = str_replace("&num;", "#", $body);

			return $body;
		});

		return $body;
	}

	/**
	 * look for mention tags and setup a second delivery chain for group/community posts if appropriate
	 *
	 * @param int $uid
	 * @param int $item_id
	 * @return boolean true if item was deleted, else false
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function tagDeliver(int $uid, int $item_id): bool
	{
		$owner = User::getOwnerDataById($uid);
		if (!DBA::isResult($owner)) {
			DI::logger()->warning('User not found, quitting here.', ['uid' => $uid]);
			return false;
		}

		if ($owner['contact-type'] != User::ACCOUNT_TYPE_COMMUNITY) {
			DI::logger()->debug('Owner is no community, quitting here.', ['uid' => $uid, 'id' => $item_id]);
			return false;
		}

		$item = Post::selectFirst(self::ITEM_FIELDLIST, ['id' => $item_id, 'gravity' => [self::GRAVITY_PARENT, self::GRAVITY_COMMENT], 'origin' => false]);
		if (!DBA::isResult($item)) {
			DI::logger()->debug('Post is an activity or origin or not found at all, quitting here.', ['id' => $item_id]);
			return false;
		}

		if ($item['gravity'] == self::GRAVITY_PARENT) {
			if (Tag::isMentioned($item['uri-id'], $owner['url'])) {
				DI::logger()->info('Mention found in tag.', ['uri' => $item['uri'], 'uid' => $uid, 'id' => $item_id, 'uri-id' => $item['uri-id'], 'guid' => $item['guid']]);
			} else {
				DI::logger()->info('Top-level post without mention is deleted.', ['uri' => $item['uri'], $uid, 'id' => $item_id, 'uri-id' => $item['uri-id'], 'guid' => $item['guid']]);
				Post\User::delete(['uri-id' => $item['uri-id'], 'uid' => $item['uid']]);
				return true;
			}

			$eventDispatcher = DI::eventDispatcher();

			$arr = [
				'item' => $item,
				'user' => $owner,
			];

			$eventDispatcher->dispatch(
				new ArrayFilterEvent(ArrayFilterEvent::ITEM_TAGGED, $arr),
			);
		} else {
			if (Tag::isMentioned($item['parent-uri-id'], $owner['url'])) {
				DI::logger()->info('Mention found in parent tag.', ['uri' => $item['uri'], 'uid' => $uid, 'id' => $item_id, 'uri-id' => $item['uri-id'], 'guid' => $item['guid']]);
			} else {
				DI::logger()->debug('No mentions found in parent, quitting here.', ['id' => $item_id, 'uri-id' => $item['uri-id'], 'guid' => $item['guid']]);
				return false;
			}
		}

		DI::logger()->info('Community post will be distributed', ['uri' => $item['uri'], 'uid' => $uid, 'id' => $item_id, 'uri-id' => $item['uri-id'], 'guid' => $item['guid']]);

		if ($owner['page-flags'] == User::PAGE_FLAGS_PRVGROUP) {
			$allow_cid = '';
			$allow_gid = '<' . Circle::FOLLOWERS . '>';
			$deny_cid  = '';
			$deny_gid  = '';
			self::performActivity($item['id'], 'announce', $uid, $allow_cid, $allow_gid, $deny_cid, $deny_gid);
		} else {
			self::performActivity($item['id'], 'announce', $uid);
		}

		DI::logger()->info('Community post had been distributed', ['uri' => $item['uri'], 'uid' => $uid, 'id' => $item_id, 'uri-id' => $item['uri-id'], 'guid' => $item['guid']]);
		return false;
	}

	/**
	 * Automatically reshare the item if the "remote_self" option is selected
	 *
	 * @param array $item
	 * @return void
	 */
	private static function autoReshare(array $item)
	{
		$ucid = Contact::getUserContactId($item['author-id'], $item['uid']);
		if (!$ucid || ($ucid != $item['contact-id'])) {
			return;
		}

		if (!DBA::exists('contact', ['id' => $ucid, 'remote_self' => LocalRelationship::MIRROR_NATIVE_RESHARE])) {
			return;
		}

		if (!in_array($item['network'], [Protocol::ACTIVITYPUB, Protocol::DFRN])) {
			return;
		}

		if (User::getById($item['uid'], ['blocked'])['blocked'] ?? false) {
			return;
		}

		if ($item['gravity'] == self::GRAVITY_PARENT) {
			$id     = $item['id'];
			$guid   = $item['guid'];
			$uri_id = $item['uri-id'];
		} elseif ($item['gravity'] == self::GRAVITY_ACTIVITY && $item['verb'] == Activity::ANNOUNCE) {
			$post = Post::selectFirst(['id', 'guid', 'uri-id'], ['uri-id' => $item['parent-uri-id'], 'uid' => [0, $item['uid']]]);
			if (!DBA::isResult($post)) {
				DI::logger()->warning('No parent post found for reshare', ['uri-id' => $item['parent-uri-id'], 'uid' => $item['uid']]);
				return;
			}
			$id     = $post['id'];
			$guid   = $post['guid'];
			$uri_id = $post['uri-id'];
		} else {
			return;
		}

		DI::logger()->info('Automatically reshare item', ['gravity' => $item['gravity'], 'uid' => $item['uid'], 'id' => $id, 'guid' => $guid, 'uri-id' => $uri_id]);

		self::performActivity($id, 'announce', $item['uid']);
	}

	public static function isRemoteSelf(array $contact, array &$datarray): bool
	{
		if ($contact['remote_self'] != LocalRelationship::MIRROR_OWN_POST) {
			return false;
		}

		// Prevent the forwarding of posts that are forwarded
		if (!empty($datarray['extid']) && ($datarray['extid'] == Protocol::DFRN)) {
			DI::logger()->info('Already forwarded');
			return false;
		}

		// Prevent to forward already forwarded posts
		if ($datarray['app'] == DI::baseUrl()->getHost()) {
			DI::logger()->info('Already forwarded (second test)');
			return false;
		}

		// Only forward posts
		if ($datarray['verb'] != Activity::POST) {
			DI::logger()->info('No post');
			return false;
		}

		if (($contact['network'] != Protocol::FEED) && ($datarray['private'] == self::PRIVATE)) {
			DI::logger()->info('Not public');
			return false;
		}

		if (User::getById($contact['uid'], ['blocked'])['blocked'] ?? false) {
			DI::logger()->info('User is blocked', ['contact' => $contact]);
			return false;
		}

		$datarray2 = $datarray;
		DI::logger()->info('remote-self start', ['contact' => $contact['url'], 'remote_self' => $contact['remote_self'], 'item' => $datarray]);

		$self = DBA::selectFirst(
			'contact',
			['id', 'name', 'url', 'thumb'],
			['uid' => $contact['uid'], 'self' => true],
		);
		if (!DBA::isResult($self)) {
			DI::logger()->error('Self contact not found', ['uid' => $contact['uid']]);
			return false;
		}

		$datarray['contact-id'] = $self['id'];

		$datarray['author-name']   = $datarray['owner-name'] = $self['name'];
		$datarray['author-link']   = $datarray['owner-link'] = $self['url'];
		$datarray['author-avatar'] = $datarray['owner-avatar'] = $self['thumb'];

		unset($datarray['edited']);

		unset($datarray['network']);
		unset($datarray['owner-id']);
		unset($datarray['author-id']);

		if ($contact['network'] != Protocol::FEED) {
			$old_uri_id       = $datarray['uri-id'] ?? 0;
			$datarray['guid'] = System::createUUID();
			unset($datarray['plink']);
			$datarray['uri']    = DI::postUriGenerator()->newURI($datarray['guid']);
			$datarray['uri-id'] = ItemURI::getIdByURI($datarray['uri']);
			$datarray['extid']  = Protocol::DFRN;
			$urlpart            = parse_url((string) $datarray2['author-link']);
			$datarray['app']    = $urlpart['host'];
			if (!empty($old_uri_id)) {
				Post\Media::copy($old_uri_id, $datarray['uri-id']);
			}

			unset($datarray['parent-uri']);
			unset($datarray['thr-parent']);

			// Store the original post
			$result = self::insert($datarray2);
			DI::logger()->info('remote-self post original item', ['contact' => $contact['url'], 'result' => $result, 'item' => $datarray2]);
		} else {
			$datarray['app'] = 'Feed';
			$result          = true;
		}

		if ($result) {
			unset($datarray['private']);
		}

		return (bool) $result;
	}

	/**
	 *
	 * @param string $s
	 * @param int    $uid
	 * @param array  $item
	 * @param int    $cid
	 * @return string
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function fixPrivatePhotos(string $s, int $uid, ?array $item = null, int $cid = 0): string
	{
		if (DI::config()->get('system', 'disable_embedded')) {
			return $s;
		}

		DI::logger()->info('check for photos');
		$site = substr(DI::baseUrl(), strpos(DI::baseUrl(), '://'));

		$orig_body = $s;
		$new_body  = '';

		$img_start    = strpos($orig_body, '[img');
		$img_st_close = ($img_start !== false ? strpos(substr($orig_body, $img_start), ']') : false);
		$img_len      = ($img_start !== false ? strpos(substr($orig_body, $img_start + $img_st_close + 1), '[/img]') : false);

		while (($img_st_close !== false) && ($img_len !== false)) {
			$img_st_close++; // make it point to AFTER the closing bracket
			$image = substr($orig_body, $img_start + $img_st_close, $img_len);

			DI::logger()->info('found photo', ['image' => $image]);

			if (stristr($image, $site . '/photo/')) {
				// Only embed locally hosted photos
				$replace = false;
				$i       = basename($image);
				$i       = str_replace(['.jpg', '.png', '.gif'], ['', '', ''], $i);
				$x       = strpos($i, '-');

				if ($x) {
					$res   = substr($i, $x + 1);
					$i     = substr($i, 0, $x);
					$photo = Photo::getPhotoForUser($uid, $i, (int) $res);
					if (DBA::isResult($photo)) {
						/*
						 * Check to see if we should replace this photo link with an embedded image
						 * 1. No need to do so if the photo is public
						 * 2. If there's a contact-id provided, see if they're in the access list
						 *    for the photo. If so, embed it.
						 * 3. Otherwise, if we have an item, see if the item permissions match the photo
						 *    permissions, regardless of order but first check to see if they're an exact
						 *    match to save some processing overhead.
						 */
						if (self::hasPermissions($photo)) {
							if ($cid) {
								$recips = self::enumeratePermissions($photo);
								if (in_array($cid, $recips)) {
									$replace = true;
								}
							} elseif ($item) {
								if (self::samePermissions($uid, $item, $photo)) {
									$replace = true;
								}
							}
						}
						if ($replace) {
							$photo_img = Photo::getImageForPhoto($photo);
							// If a custom width and height were specified, apply before embedding
							if (preg_match("/\[img\=([0-9]*)x([0-9]*)\]/is", substr($orig_body, $img_start, $img_st_close), $match)) {
								DI::logger()->info('scaling photo');

								$width  = intval($match[1]);
								$height = intval($match[2]);

								$photo_img->scaleDown(max($width, $height));
							}

							$data = $photo_img->asString();
							$type = $photo_img->getType();

							DI::logger()->info('replacing photo');
							$image = 'data:' . $type . ';base64,' . base64_encode((string) $data);
							DI::logger()->debug('replaced', ['image' => $image]);
						}
					}
				}
			}

			$new_body  = $new_body . substr($orig_body, 0, $img_start + $img_st_close) . $image . '[/img]';
			$orig_body = substr($orig_body, $img_start + $img_st_close + $img_len + strlen('[/img]'));

			$img_start    = strpos($orig_body, '[img');
			$img_st_close = ($img_start !== false ? strpos(substr($orig_body, $img_start), ']') : false);
			$img_len      = ($img_start !== false ? strpos(substr($orig_body, $img_start + $img_st_close + 1), '[/img]') : false);
		}

		$new_body = $new_body . $orig_body;

		return $new_body;
	}

	private static function hasPermissions(array $obj)
	{
		return !empty($obj['allow_cid']) || !empty($obj['allow_gid'])
			|| !empty($obj['deny_cid']) || !empty($obj['deny_gid']);
	}

	// @TODO $uid is unused parameter
	private static function samePermissions($uid, array $obj1, array $obj2): bool
	{
		// first part is easy. Check that these are exactly the same.
		if (($obj1['allow_cid'] == $obj2['allow_cid'])
			&& ($obj1['allow_gid'] == $obj2['allow_gid'])
			&& ($obj1['deny_cid'] == $obj2['deny_cid'])
			&& ($obj1['deny_gid'] == $obj2['deny_gid'])
		) {
			return true;
		}

		// This is harder. Parse all the permissions and compare the resulting set.
		$recipients1 = self::enumeratePermissions($obj1);
		$recipients2 = self::enumeratePermissions($obj2);
		sort($recipients1);
		sort($recipients2);

		/// @TODO Comparison of arrays, maybe use array_diff_assoc() here?
		return ($recipients1 == $recipients2);
	}

	/**
	 * Returns an array of contact-ids that are allowed to see this object
	 *
	 * @param array $obj              Item array with at least uid, allow_cid, allow_gid, deny_cid and deny_gid
	 * @param bool  $check_dead       Prunes unavailable contacts from the result
	 * @param bool  $expand_followers Expand the list of followers
	 * @return array
	 * @throws \Exception
	 */
	public static function enumeratePermissions(array $obj, bool $check_dead = false, bool $expand_followers = true): array
	{
		$aclFormatter = DI::aclFormatter();

		if (!$expand_followers && (!empty($obj['deny_cid']) || !empty($obj['deny_gid']))) {
			$expand_followers = true;
		}

		$allow_people  = $aclFormatter->expand($obj['allow_cid']);
		$allow_circles = Circle::expand($obj['uid'], $aclFormatter->expand($obj['allow_gid']), $check_dead, $expand_followers);
		$deny_people   = $aclFormatter->expand($obj['deny_cid']);
		$deny_circles  = Circle::expand($obj['uid'], $aclFormatter->expand($obj['deny_gid']), $check_dead);
		$recipients    = array_unique(array_merge($allow_people, $allow_circles));
		$deny          = array_unique(array_merge($deny_people, $deny_circles));
		$recipients    = array_diff($recipients, $deny);
		return $recipients;
	}

	public static function expire(int $uid, int $days, string $network = "", bool $force = false): int
	{
		if (!$uid || ($days < 1)) {
			return 0;
		}

		$condition = [
			"`uid` = ? AND NOT `deleted` AND `gravity` = ?",
			$uid, self::GRAVITY_PARENT,
		];

		/*
		 * $expire_network_only = save your own wall posts
		 * and just expire conversations started by others
		 */
		$expire_network_only = DI::pConfig()->get($uid, 'expire', 'network_only', false);

		if ($expire_network_only) {
			$condition[0] .= " AND NOT `wall`";
		}

		if ($network != "") {
			$condition[0] .= " AND `network` = ?";
			$condition[] = $network;
		}

		$condition[0] .= " AND `received` < ?";
		$condition[] = DateTimeFormat::utc('now - ' . $days . ' day');

		$items = Post::select(['resource-id', 'starred', 'id', 'post-type', 'uid', 'uri-id'], $condition);

		if (!DBA::isResult($items)) {
			return 0;
		}

		$expire_items = (bool) DI::pConfig()->get($uid, 'expire', 'items', true);

		// Forcing expiring of items - but not notes and marked items
		if ($force) {
			$expire_items = true;
		}

		$expire_notes   = (bool) DI::pConfig()->get($uid, 'expire', 'notes', true);
		$expire_starred = (bool) DI::pConfig()->get($uid, 'expire', 'starred', true);
		$expire_photos  = (bool) DI::pConfig()->get($uid, 'expire', 'photos', false);

		$expired = 0;

		$priority = DI::config()->get('system', 'expire-notify-priority');

		while ($item = Post::fetch($items)) {
			// don't expire filed items
			if (DBA::exists('post-category', ['uri-id' => $item['uri-id'], 'uid' => $item['uid'], 'type' => Post\Category::FILE])) {
				continue;
			}

			// don't expire featured posts
			if (DBA::exists('post-collection', ['uri-id' => $item['uri-id'], 'type' => Post\Collection::FEATURED])) {
				continue;
			}

			// Only expire posts, not photos and photo comments

			if (!$expire_photos && !empty($item['resource-id'])) {
				continue;
			} elseif (!$expire_starred && intval($item['starred'])) {
				continue;
			} elseif (!$expire_notes && ($item['post-type'] == self::PT_PERSONAL_NOTE)) {
				continue;
			} elseif (!$expire_items && ($item['post-type'] != self::PT_PERSONAL_NOTE)) {
				continue;
			}

			self::markForDeletionById($item['id'], $priority);

			++$expired;
		}
		DBA::close($items);
		DI::logger()->notice('Expired', ['user' => $uid, 'days' => $days, 'network' => $network, 'force' => $force, 'expired' => $expired, 'expire items' => $expire_items, 'expire notes' => $expire_notes, 'expire starred' => $expire_starred, 'expire photos' => $expire_photos, 'condition' => $condition]);
		return $expired;
	}

	public static function firstPostDate(int $uid, bool $wall = false)
	{
		$user = User::getById($uid, ['register_date']);
		if (empty($user)) {
			return false;
		}

		$condition = [
			"`uid` = ? AND `wall` = ? AND NOT `deleted` AND `visible` AND `received` >= ?",
			$uid, $wall, $user['register_date'],
		];
		$params = ['order' => ['received' => false]];
		$thread = Post::selectFirstThread(['received'], $condition, $params);
		if (DBA::isResult($thread)) {
			$postdate = substr(DateTimeFormat::local($thread['received']), 0, 10);
			return $postdate;
		}
		return false;
	}

	/**
	 * add/remove activity to an item
	 *
	 * Toggle activities as like,dislike,attend of an item
	 *
	 * @param int    $item_id
	 * @param string $verb
	 *            Activity verb. One of
	 *            like, unlike, dislike, undislike, attendyes, unattendyes,
	 *            attendno, unattendno, attendmaybe, unattendmaybe,
	 *            announce, unannounce, react, unreact
	 * @param int    $uid
	 * @param string $allow_cid
	 * @param string $allow_gid
	 * @param string $deny_cid
	 * @param string $deny_gid
	 * @param string $reaction  Emoji for the "react" and "unreact" verbs
	 * @return bool
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function performActivity(int $item_id, string $verb, int $uid, ?string $allow_cid = null, ?string $allow_gid = null, ?string $deny_cid = null, ?string $deny_gid = null, string $reaction = ''): bool
	{
		if (empty($uid)) {
			return false;
		}

		DI::logger()->notice('Start create activity', ['verb' => $verb, 'item' => $item_id, 'user' => $uid, 'reaction' => $reaction]);

		$isReactionVerb = in_array($verb, ['react', 'unreact']);
		if ($isReactionVerb ? !EmojiReaction::isReaction($reaction) : $reaction !== '') {
			DI::logger()->notice('Invalid reaction', ['reaction' => $reaction, 'item' => $item_id]);
			return false;
		}

		$item = Post::selectFirst(self::ITEM_FIELDLIST, ['id' => $item_id]);
		if (!DBA::isResult($item)) {
			DI::logger()->warning('Post had not been fetched', ['id' => $item_id]);
			return false;
		}

		$uri_id = $item['uri-id'];

		if (!in_array($item['uid'], [0, $uid])) {
			return false;
		}

		if (!in_array($verb, ['view', 'unview']) && !Post::exists(['uri-id' => $item['parent-uri-id'], 'uid' => $uid])) {
			$stored = self::storeForUserByUriId($item['parent-uri-id'], $uid, ['post-reason' => Item::PR_ACTIVITY]);
			if (($item['parent-uri-id'] == $item['uri-id']) && !empty($stored)) {
				$item = Post::selectFirst(self::ITEM_FIELDLIST, ['id' => $stored]);
				if (!DBA::isResult($item)) {
					DI::logger()->info('Could not fetch just created item - should not happen', ['stored' => $stored, 'uid' => $uid, 'uri-id' => $uri_id]);
					return false;
				}
			}
		}

		// Retrieves the local post owner
		$owner = User::getOwnerDataById($uid);
		if (empty($owner)) {
			DI::logger()->info('Empty owner for user', ['uid' => $uid]);
			return false;
		}

		// Retrieve the current logged in user's public contact
		$author_id = Contact::getPublicIdByUserId($uid);
		if (empty($author_id)) {
			DI::logger()->info('Empty public contact');
			return false;
		}

		$activity = null;
		switch ($verb) {
			case 'like':
			case 'unlike':
				$activity = Activity::LIKE;
				break;
			case 'dislike':
			case 'undislike':
				$activity = Activity::DISLIKE;
				break;
			case 'attendyes':
			case 'unattendyes':
				$activity = Activity::ATTEND;
				break;
			case 'attendno':
			case 'unattendno':
				$activity = Activity::ATTENDNO;
				break;
			case 'attendmaybe':
			case 'unattendmaybe':
				$activity = Activity::ATTENDMAYBE;
				break;
			case 'follow':
			case 'unfollow':
				$activity = Activity::FOLLOW;
				break;
			case 'announce':
			case 'unannounce':
				$activity = Activity::ANNOUNCE;
				break;
			case 'view':
			case 'unview':
				$activity = Activity::VIEW;
				break;
			case 'react':
			case 'unreact':
				// Positive reactions are sent as likes, so that systems without emoji reactions show them as well
				$activity = EmojiReaction::isPositiveReaction($reaction) ? Activity::LIKE : Activity::EMOJIREACT;
				break;
			default:
				DI::logger()->warning('unknown verb', ['verb' => $verb, 'item' => $item_id]);
				return false;
		}

		$mode = Strings::startsWith($verb, 'un') ? 'delete' : 'create';

		// Enable activity toggling instead of on/off
		$event_verb_flag = $activity === Activity::ATTEND || $activity === Activity::ATTENDNO || $activity === Activity::ATTENDMAYBE;

		// Look for an existing verb row
		// Event participation activities are mutually exclusive, only one of them can exist at all times.
		if ($event_verb_flag) {
			$verbs = [Activity::ATTEND, Activity::ATTENDNO, Activity::ATTENDMAYBE];

			// Translate to the index based activity index
			$vids = [];
			foreach ($verbs as $verb) {
				$vids[] = Verb::getID($verb);
			}
		} elseif ($reaction !== '') {
			// A reaction is stored as "Like", unless the user already has a like on the post
			$vids = [Verb::getID(Activity::LIKE), Verb::getID(Activity::EMOJIREACT)];
		} else {
			$vids = Verb::getID($activity);
		}

		$condition = [
			'vid'       => $vids, 'deleted' => false, 'gravity' => self::GRAVITY_ACTIVITY,
			'author-id' => $author_id, 'uid' => $uid, 'thr-parent-id' => $uri_id,
		];
		if ($reaction !== '') {
			$condition = DBA::mergeConditions($condition, ['BINARY `body` = ?', $reaction]);
		} elseif (in_array($activity, [Activity::LIKE, Activity::DISLIKE])) {
			// Likes with an emoji are reactions, plain likes have no body or the verb as body
			$condition = DBA::mergeConditions($condition, ["(`body` IS NULL OR `body` IN ('', ?))", $activity]);
		}
		$like_item = Post::selectFirst(['id', 'guid', 'verb'], $condition);

		if (DBA::isResult($like_item)) {
			if ($reaction !== '') {
				$activity = $like_item['verb'];
			}

			/**
			 * Truth table for existing activities
			 *
			 * |          Inputs            ||      Outputs      |
			 * |----------------------------||-------------------|
			 * |  Mode  | Event | Same verb || Delete? | Return? |
			 * |--------|-------|-----------||---------|---------|
			 * | create |  Yes  |    Yes    ||   No    |   Yes   |
			 * | create |  Yes  |    No     ||   Yes   |   No    |
			 * | create |  No   |    Yes    ||   No    |   Yes   |
			 * | create |  No   |    No     ||        N/A†       |
			 * | delete |  Yes  |    Yes    ||   Yes   |   N/A‡  |
			 * | delete |  Yes  |    No     ||   No    |   N/A‡  |
			 * | delete |  No   |    Yes    ||   Yes   |   N/A‡  |
			 * | delete |  No   |    No     ||        N/A†       |
			 * |--------|-------|-----------||---------|---------|
			 * |   A    |   B   |     C     || A xor C | !B or C |
			 *
			 * † Can't happen: It's impossible to find an existing non-event activity without
			 *                 the same verb because we are only looking for this single verb.
			 *
			 * ‡ The "mode = delete" is returning early whether an existing activity was found or not.
			 */
			if ($mode == 'create' xor $like_item['verb'] == $activity) {
				self::markForDeletionById($like_item['id']);
			}

			if (!$event_verb_flag || $like_item['verb'] == $activity) {
				return true;
			}
		}

		// No need to go further if we aren't creating anything
		if ($mode == 'delete') {
			return true;
		}

		$objtype = $item['resource-id'] ? Activity\ObjectType::IMAGE : Activity\ObjectType::NOTE;

		$new_item = [
			'guid'        => System::createUUID(),
			'uri'         => DI::postUriGenerator()->newURI(),
			'uid'         => $uid,
			'contact-id'  => $owner['id'],
			'wall'        => $item['wall'],
			'origin'      => 1,
			'network'     => Protocol::DFRN,
			'protocol'    => Conversation::PARCEL_DIRECT,
			'direction'   => Conversation::PUSH,
			'gravity'     => self::GRAVITY_ACTIVITY,
			'parent'      => $item['id'],
			'thr-parent'  => $item['uri'],
			'owner-id'    => $author_id,
			'author-id'   => $author_id,
			'body'        => $reaction ?: $activity,
			'verb'        => $activity,
			'object-type' => $objtype,
			'allow_cid'   => $allow_cid ?? $item['allow_cid'],
			'allow_gid'   => $allow_gid ?? $item['allow_gid'],
			'deny_cid'    => $deny_cid  ?? $item['deny_cid'],
			'deny_gid'    => $deny_gid  ?? $item['deny_gid'],
			'visible'     => 1,
			'unseen'      => 1,
		];

		if ($new_item['allow_gid'] || $new_item['allow_cid'] || $new_item['deny_gid'] || $new_item['deny_cid']) {
			$new_item['private'] = Item::PRIVATE;
		}

		if (in_array($activity, [Activity::LIKE, Activity::DISLIKE])) {
			$signed = Diaspora::createLikeSignature($uid, $new_item);
			if (!empty($signed)) {
				$new_item['diaspora_signed_text'] = json_encode($signed);
			}
		}

		self::insert($new_item, Worker::PRIORITY_HIGH);

		// If the parent item isn't visible then set it to visible
		// @todo Check if this is still needed
		if (!$item['visible']) {
			self::update(['visible' => true], ['id' => $item['id']]);
		}
		return true;
	}

	/**
	 * Fetch the SQL condition for the given user id
	 *
	 * @param integer $owner_id User ID for which the permissions should be fetched
	 * @return array condition
	 * @deprecated 2026.11 - Use \Friendica\Security\PostPermissions::getConditionArray() instead
	 * @see \Friendica\Security\PostPermissions::getConditionArray()
	 */
	public static function getPermissionsConditionArrayByUserId(int $owner_id): array
	{
		return DI::postPermissions()->getConditionArray($owner_id);
	}

	/**
	 * Get a permission SQL string for the given user
	 *
	 * @param int $owner_id
	 * @param string $table
	 * @return string
	 * @deprecated 2026.11 - Use \Friendica\Security\PostPermissions::getSQL() instead
	 * @see \Friendica\Security\PostPermissions::getSQL()
	 */
	public static function getPermissionsSQLByUserId(int $owner_id, string $table = ''): string
	{
		return DI::postPermissions()->getSQL($owner_id, $table);
	}

	/**
	 * get translated item type
	 *
	 * @param array                $item
	 * @param \Friendica\Core\L10n $l10n
	 * @return string
	 */
	public static function postType(array $item, \Friendica\Core\L10n $l10n): string
	{
		if (!empty($item['event-id'])) {
			return $l10n->t('event');
		} elseif (!empty($item['resource-id'])) {
			return $l10n->t('photo');
		} elseif ($item['gravity'] == self::GRAVITY_ACTIVITY) {
			return $l10n->t('activity');
		} elseif ($item['gravity'] == self::GRAVITY_COMMENT) {
			return $l10n->t('comment');
		}

		return $l10n->t('post');
	}

	/**
	 * Convert the given body to HTML and let addons modify the result
	 *
	 * @param array  $item          Item array
	 * @param string $render_body   Body to be converted
	 * @param string $original_body Original body used for the cache hash
	 * @return array Item array with updated "rendered-html" and "rendered-hash"
	 */
	private static function renderBody(array $item, string $render_body, string $original_body): array
	{
		$item['rendered-html'] = BBCode::convertForUriId($item['uri-id'], $render_body);
		$item['rendered-hash'] = hash('md5', BBCode::VERSION . '::' . $original_body);

		$hook_data = [
			'rendered-html' => $item['rendered-html'],
			'rendered-hash' => $item['rendered-hash'],
			'item'          => $item,
		];

		$hook_data = DI::eventDispatcher()->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::CACHE_ITEM, $hook_data),
		)->getArray();

		$item['rendered-html'] = $hook_data['rendered-html'];
		$item['rendered-hash'] = $hook_data['rendered-hash'];

		return $item;
	}

	/**
	 * Sets the "rendered-html" field of the provided item
	 *
	 * Body is preserved to avoid side-effects as we modify it just-in-time for spoilers and private image links
	 *
	 * @param array $item
	 *
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @todo Remove reference, simply return "rendered-html" and "rendered-hash"
	 */
	private static function putInCache(&$item)
	{
		// Save original body to prevent addons to modify it
		$body = $item['body'];

		$rendered_hash = $item['rendered-hash'] ?? '';
		$rendered_html = $item['rendered-html'] ?? '';

		if (
			$rendered_hash == ''
			|| $rendered_html == ''
			|| $rendered_hash != hash('md5', BBCode::VERSION . '::' . $body)
			|| DI::config()->get('system', 'ignore_cache')
		) {
			$item = self::renderBody($item, (string) $item['body'], (string) $body);

			// Update if the generated values differ from the existing ones
			if ((($rendered_hash != $item['rendered-hash']) || ($rendered_html != $item['rendered-html'])) && !empty($item['id'])) {
				self::update(
					[
						'rendered-html' => $item['rendered-html'],
						'rendered-hash' => $item['rendered-hash'],
					],
					['id' => $item['id']],
				);
			}
		}

		$item['body'] = $body;
	}

	/**
	 * Given an item array, convert the body element from bbcode to html and add smilie icons.
	 * If attach is true, also add icons for item attachments.
	 *
	 * @param array   $item Record from item table
	 * @param boolean $attach If true, add icons for item attachments as well
	 * @param boolean $is_preview Whether this is a preview
	 * @param boolean $only_cache Whether only cached HTML should be updated
	 * @return string item body html
	 * @throws \Friendica\Network\HTTPException\InternalServerErrorException
	 * @throws \ImagickException
	 */
	public static function prepareBody(array &$item, bool $attach = false, bool $is_preview = false, bool $only_cache = false): string
	{
		$appHelper       = DI::appHelper();
		$uid             = DI::userSession()->getLocalUserId();
		$eventDispatcher = DI::eventDispatcher();

		$hook_data = [
			'item' => $item,
		];

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PREPARE_POST_START, $hook_data),
		)->getArray();

		$item = $hook_data['item'] ?? $item;

		$tags = Tag::populateFromItem($item);

		$item['tags']              = $tags['tags'];
		$item['hashtags']          = $tags['hashtags'];
		$item['mentions']          = $tags['mentions'];
		$item['implicit_mentions'] = $tags['implicit_mentions'];

		// In order to provide theme developers more possibilities, event items
		// are treated differently.
		if ($item['object-type'] === Activity\ObjectType::EVENT && isset($item['event-id'])) {
			$ev = Event::getItemHTML($item);

			if ($attach) {
				$splitAttachments = DI::postMediaRepository()->splitAttachments($item['uri-id'], [], $item['has-media'] ?? false, $uid != 0);
				$splitAttachments = self::moveExternalMedia($splitAttachments, $item, $uid);

				$ev = self::addVisualAttachments($splitAttachments['visual'], $item, $ev, false, $uid);
				$ev = self::addNonVisualAttachments($splitAttachments['additional'], $item, $ev, $uid);
				$ev = self::addHiddenAttachments($splitAttachments['hidden'], $item, $ev);
			}

			return $ev;
		}

		if (!$is_preview) {
			$item['body'] = preg_replace("#\s*\[attachment .*?].*?\[/attachment]\s*#ism", "\n", (string) $item['body']);
			$item['body'] = Post\Media::removeFromEndOfBody($item['body'] ?? '');
			$item['body'] = Post\Media::replaceImage($item['body']);
		}

		$body = $item['body'];
		if ($is_preview) {
			$item['body'] = preg_replace("#\s*\[attachment .*?].*?\[/attachment]\s*#ism", "\n", (string) $item['body']);
		}

		$fields = ['uri-id', 'uri', 'body', 'title', 'author-name', 'author-link', 'author-avatar', 'author-gsid', 'guid', 'created', 'plink', 'network', 'has-media', 'quote-uri-id', 'post-type'];

		$shared_uri_id      = 0;
		$shared_links       = [];
		$quote_shared_links = [];
		$shared_item        = [];

		$shared = DI::contentItem()->getSharedPost($item, $fields);
		if (!empty($shared['post']) && !self::containsEmbed($body, $shared['post']['uri']) && !self::containsEmbed($body, $shared['post']['plink'] ?? '')) {
			$shared_item         = $shared['post'];
			$shared_item['body'] = Post\Media::removeFromEndOfBody($shared_item['body']);
			$shared_item['body'] = Post\Media::replaceImage($shared_item['body']);
			$quote_uri_id        = $shared['post']['uri-id'];
			$shared_links[]      = strtolower((string) $shared['post']['uri']);
			$item['body']        = BBCode::removeSharedData($item['body']);
		} elseif (empty($item['quote-uri-id']) && ($item['network'] != Protocol::DIASPORA)) {
			$media = Post\Media::getByURIId($item['uri-id'], [PostMedia::TYPE_ACTIVITY]);
			if (!empty($media) && ($media[0]['media-uri-id'] != $item['uri-id'])) {
				$shared_item = Post::selectFirst($fields, ['uri-id' => $media[0]['media-uri-id'], 'uid' => [$item['uid'], 0]]);
				if (empty($shared_item['uri-id'])) {
					$shared_item = Post::selectFirst($fields, ['plink' => $media[0]['url'], 'uid' => [$item['uid'], 0]]);
				} elseif (!in_array(strtolower((string) $media[0]['url']), $shared_links)) {
					$shared_links[] = strtolower((string) $media[0]['url']);
				}

				if (empty($shared_item['uri-id'])) {
					$shared_item    = Post::selectFirst($fields, ['uri' => $media[0]['url'], 'uid' => [$item['uid'], 0]]);
					$shared_links[] = strtolower((string) $media[0]['url']);
				}

				if (!empty($shared_item['uri-id'])) {
					$data = BBCode::getAttachmentData($shared_item['body']);
					if (!empty($data['url'])) {
						$quote_shared_links[] = $data['url'];
					}

					$quote_uri_id = $shared_item['uri-id'];
				}
			}
		} elseif (!empty($item['quote-uri'])) {
			DI::logger()->notice('Quote-uri specified, but it had not been found on the system.', ['uri-id' => $item['uri-id'], 'quote-uri' => $item['quote-uri']]);
			$item['body'] .= "\n[hr]\nRE: [url]" . $item['quote-uri'] . '[/url]';
		}

		if (!empty($quote_uri_id)) {
			if (isset($shared_item['plink'])) {
				$item['body'] .= "\n" . DI::contentItem()->createSharedBlockByArray($shared_item, false, true);
			} else {
				DI::logger()->warning('Missing plink in shared item', ['item' => $item, 'shared' => $shared, 'quote_uri_id' => $quote_uri_id, 'shared_item' => $shared_item]);
			}
		}

		$sharedSplitAttachments = [];

		if (!empty($shared_item['uri-id'])) {
			$shared_uri_id          = $shared_item['uri-id'];
			$shared_links[]         = strtolower((string) $shared_item['plink']);
			$sharedSplitAttachments = DI::postMediaRepository()->splitAttachments($shared_uri_id, [], $shared_item['has-media'], $uid != 0);
			$shared_links           = array_merge($shared_links, $sharedSplitAttachments['visual']->column('url'));
			$shared_links           = array_merge($shared_links, $sharedSplitAttachments['link']->column('url'));
			$shared_links           = array_merge($shared_links, $sharedSplitAttachments['additional']->column('url'));
			$item['body']           = self::replaceVisualAttachments($sharedSplitAttachments['visual'], $item['body']);
		}

		$itemSplitAttachments = DI::postMediaRepository()->splitAttachments($item['uri-id'], $shared_links, $item['has-media'] ?? false, $uid != 0);
		$item['body']         = self::replaceVisualAttachments($itemSplitAttachments['visual'], $item['body'] ?? '');

		// Images that are hidden from the visitor must not be rendered from the body.
		// The result differs per viewer, so it must not be stored in the shared cache.
		$hidden_urls  = self::getHiddenImageUrls($itemSplitAttachments['hidden']);
		$hidden_urls  = array_merge($hidden_urls, self::getHiddenImageUrls($sharedSplitAttachments['hidden'] ?? new PostMedias()));
		$visible_body = Post\Media::removeImagesByUrl($hidden_urls, $item['body']);

		if (!$only_cache && ($visible_body !== $item['body'])) {
			$item = self::renderBody($item, $visible_body, $body);
		} else {
			self::putInCache($item);
		}
		$item['body'] = $body;
		$s            = $item["rendered-html"];

		if ($only_cache) {
			return '';
		}

		// Compile eventual content filter reasons
		$filter_reasons = [];
		if (!$is_preview && DI::userSession()->getPublicContactId() != $item['author-id']) {
			if (!empty($item['user-blocked-author']) || !empty($item['user-blocked-owner'])) {
				$filter_reasons[] = DI::l10n()->t('%s is blocked', $item['author-name']);
			} elseif (!empty($item['user-ignored-author']) || !empty($item['user-ignored-owner'])) {
				$filter_reasons[] = DI::l10n()->t('%s is ignored', $item['author-name']);
			} elseif (!empty($item['user-collapsed-author']) || !empty($item['user-collapsed-owner'])) {
				$filter_reasons[] = DI::l10n()->t('Content from %s is collapsed', $item['author-name']);
			}

			if ($item['sensitive'] && (!$uid || !DI::pConfig()->get($uid, 'system', 'disable_cw', false))) {
				$filter_reasons[] = DI::l10n()->t('Sensitive content');
			}

			$item['attachments'] = $itemSplitAttachments;

			$hook_data = [
				'item'           => $item,
				'filter_reasons' => $filter_reasons,
			];

			$hook_data = $eventDispatcher->dispatch(
				new ArrayFilterEvent(ArrayFilterEvent::PREPARE_POST_FILTER_CONTENT, $hook_data),
			)->getArray();

			$filter_reasons = $hook_data['filter_reasons'];
			unset($hook_data);
		}

		if (!empty($shared_item['uri-id'])) {
			if (!$s) {
				DI::logger()->notice('Unexpected empty item HTML', ['item' => $item]);
			}

			$s = self::replacePlatformIcon($s, $shared_item, $uid);
		}

		$hook_data = [
			'item'           => $item,
			'html'           => $s,
			'preview'        => $is_preview,
			'filter_reasons' => $filter_reasons,
		];

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PREPARE_POST, $hook_data),
		)->getArray();

		$s = $hook_data['html'];

		unset($hook_data);

		if (!$attach) {
			// Replace the blockquotes with quotes that are used in mails.
			$mailquote = '<blockquote type="cite" class="gmail_quote" style="margin:0 0 0 .8ex;border-left:1px #ccc solid;padding-left:1ex;">';
			$s         = str_replace(['<blockquote>', '<blockquote class="spoiler">', '<blockquote class="author">'], [$mailquote, $mailquote, $mailquote], $s);
			return $s;
		}

		$itemSplitAttachments = self::moveExternalMedia($itemSplitAttachments, $item, $uid);

		if (!empty($sharedSplitAttachments)) {
			$sharedSplitAttachments = self::moveExternalMedia($sharedSplitAttachments, $shared_item, $uid);

			$s    = self::addGallery($s, $sharedSplitAttachments['visual']);
			$s    = self::addVisualAttachments($sharedSplitAttachments['visual'], $shared_item, $s, true, $uid);
			$s    = self::addLinkAttachment($shared_uri_id ?: $item['uri-id'], $sharedSplitAttachments, $body, $s, true, $quote_shared_links, $uid, $shared_item);
			$s    = self::addNonVisualAttachments($sharedSplitAttachments['additional'], $item, $s, $uid);
			$s    = self::addHiddenAttachments($sharedSplitAttachments['hidden'], $item, $s);
			$body = BBCode::removeSharedData($body);
		}

		$pos = strpos((string) $s, BBCode::SHARED_ANCHOR);
		if ($pos) {
			$shared_html = substr((string) $s, $pos + strlen(BBCode::SHARED_ANCHOR));
			$s           = substr((string) $s, 0, $pos);
		}

		$s = self::addGallery($s, $itemSplitAttachments['visual']);
		$s = self::addVisualAttachments($itemSplitAttachments['visual'], $item, $s, false, $uid);
		$s = self::addLinkAttachment($item['uri-id'], $itemSplitAttachments, $body, $s, false, $shared_links, $uid, $item);
		$s = self::addNonVisualAttachments($itemSplitAttachments['additional'], $item, $s, $uid);
		$s = self::addHiddenAttachments($itemSplitAttachments['hidden'], $item, $s);
		$s = self::addQuestions($item, $s, $uid);

		// Map.
		if (str_contains($s, '<div class="map">') && !empty($item['coord'])) {
			$x = Map::byCoordinates(trim((string) $item['coord']));
			if ($x) {
				$s = preg_replace('/\<div class\=\"map\"\>/', '$0' . $x, $s);
			}
		}

		// Replace friendica image url size with theme preference.
		if (!empty($appHelper->getThemeInfoValue('item_image_size'))) {
			$ps = $appHelper->getThemeInfoValue('item_image_size');
			$s  = preg_replace('|(<img[^>]+src="[^"]+/photo/[0-9a-f]+)-[0-9]|', "$1-" . $ps, (string) $s);
		}

		if (!empty($shared_html)) {
			$s .= $shared_html;
		}

		$s = DI::postMediaRepository()->addEmbed($s, $uid, $item['uri-id'], $uid != 0);
		$s = DI::postMediaRepository()->gateEmbeddedIframes($s, $uid);

		$s = HTML::applyContentFilter($s, $filter_reasons);

		$hook_data = [
			'item' => $item,
			'html' => $s,
		];

		$hook_data = $eventDispatcher->dispatch(
			new ArrayFilterEvent(ArrayFilterEvent::PREPARE_POST_END, $hook_data),
		)->getArray();

		return array_key_exists('html', $hook_data) ? (string) $hook_data['html'] : $s;
	}

	/**
	 * Replace the platform icon with the icon in the style selected by the user
	 *
	 * @param string $html
	 * @param array $item
	 * @param integer $uid
	 * @return string
	 */
	private static function replacePlatformIcon(string $html, array $item, int $uid): string
	{
		if ($html === '') {
			return $html;
		}

		$dom = new \DOMDocument();
		if (empty($html) || !@$dom->loadHTML($html)) {
			return $html;
		}

		$svg = ContactSelector::networkToSVG($item['network'], $item['author-gsid'], '', $uid);
		if (empty($svg)) {
			return $html;
		}

		$xpath = new \DOMXPath($dom);
		/** @var \DOMElement $element */
		foreach ($xpath->query("//img[@class='network-svg']") as $element) {
			$src = $element->getAttributeNode('src')->nodeValue;
			if ($src == $svg) {
				continue;
			}
			$element_html = $element->ownerDocument->saveHTML($element);
			$html         = str_replace($element_html, str_replace($src, $svg, $element_html), $html);
		}
		return $html;
	}

	/**
	 * Modify links to pictures to links for the "Fancybox" gallery
	 *
	 * @param string     $s
	 * @param PostMedias $PostMedias
	 * @return string
	 */
	private static function addGallery(string $s, PostMedias $PostMedias): string
	{
		/** @var PostMedia $PostMedia */
		foreach ($PostMedias as $PostMedia) {
			if (!$PostMedia->preview || ($PostMedia->type !== PostMedia::TYPE_IMAGE)) {
				continue;
			}

			if ($PostMedia->hasDimensions()) {
				$pattern = '#<a href="' . preg_quote($PostMedia->url) . '"[^>]*>(.*?)"></a>#';

				$s = preg_replace_callback(
					$pattern,
					fn (): string => Renderer::replaceMacros(Renderer::getMarkupTemplate('content/image/single_with_height_allocation.tpl'), [
						'$image'               => $PostMedia,
						'$allocated_height'    => $PostMedia->getAllocatedHeight(),
						'$allocated_max_width' => ($PostMedia->previewWidth ?? $PostMedia->width) . 'px',
					]),
					(string) $s,
				);
			} else {
				$s = str_replace('<a href="' . $PostMedia->url . '"', '<a data-fancybox="uri-id-' . $PostMedia->uriId . '" href="' . $PostMedia->url . '"', $s);
			}
		}

		return $s;
	}

	private static function containsEmbed(string $body, string $url): bool
	{
		$contains = false;

		if (preg_match_all("/\[audio\]([^\[\]]*)\[\/audio\]/Usi", $body, $embeds)) {
			$contains = in_array($url, $embeds[1]);
		}

		if (!$contains && preg_match_all("/\[video\]([^\[\]]*)\[\/video\]/Usi", $body, $embeds)) {
			$contains = in_array($url, $embeds[1]);
		}

		if (!$contains && preg_match_all("/\[embed\]([^\[\]]*)\[\/embed\]/Usi", $body, $embeds)) {
			$contains = in_array($url, $embeds[1]);
		}

		return $contains;
	}

	/**
	 * Check if the body contains a link
	 *
	 * @param string $body
	 * @param string $url
	 * @param int    $type
	 * @return bool
	 */
	public static function containsLink(string $body, string $url, int $type = 0): bool
	{
		// Make sure that for example site parameters aren't used when testing if the link is contained in the body
		$urlparts = parse_url($url);
		if (empty($urlparts)) {
			return false;
		}

		unset($urlparts['query']);
		unset($urlparts['fragment']);

		try {
			$url = (string) Uri::fromParts((array) $urlparts);
		} catch (\InvalidArgumentException) {
			DI::logger()->notice('Invalid URL', ['$url' => $url, '$urlparts' => $urlparts]);
			/* See https://github.com/friendica/friendica/issues/12113
			 * Malformed URLs will result in a Fatal Error
			 */
			return false;
		}

		// Remove media links to only search in embedded content
		// @todo Check images for image link, audio for audio links, ...
		if (in_array($type, [PostMedia::TYPE_AUDIO, PostMedia::TYPE_VIDEO, PostMedia::TYPE_IMAGE])) {
			$body = preg_replace("/\[url=[^\[\]]*\](.*)\[\/url\]/Usi", ' $1 ', $body);
		}

		if (strpos((string) $body, $url)) {
			return true;
		}

		foreach ([0, 1, 2] as $size) {
			if (
				preg_match('#/photo/.*-' . $size . '\.#ism', $url)
				&& strpos((string) preg_replace('#(/photo/.*)-[012]\.#ism', '$1-' . $size . '.', (string) $body), $url)
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Replace visual attachments in the body
	 *
	 * @param PostMedias $PostMedias
	 * @param string     $body
	 * @return string modified body
	 */
	private static function replaceVisualAttachments(PostMedias $PostMedias, string $body): string
	{
		DI::profiler()->startRecording('rendering');

		/** @var PostMedia $PostMedia */
		foreach ($PostMedias as $PostMedia) {
			if ($PostMedia->preview) {
				if (DI::baseUrl()->isLocalUri($PostMedia->preview)) {
					continue;
				}
				$proxy   = DI::baseUrl() . $PostMedia->getPreviewPath(Proxy::SIZE_LARGE);
				$search  = ['[img=' . $PostMedia->preview . ']', ']' . $PostMedia->preview . '[/img]'];
				$replace = ['[img=' . $proxy . ']', ']' . $proxy . '[/img]'];

				$body = str_replace($search, $replace, $body);
			} elseif ($PostMedia->mimetype->type == 'image') {
				if (DI::baseUrl()->isLocalUri($PostMedia->url)) {
					continue;
				}
				$proxy   = DI::baseUrl() . $PostMedia->getPreviewPath(Proxy::SIZE_LARGE);
				$search  = ['[img=' . $PostMedia->url . ']', ']' . $PostMedia->url . '[/img]'];
				$replace = ['[img=' . $proxy . ']', ']' . $proxy . '[/img]'];

				$body = str_replace($search, $replace, $body);
			}
		}
		DI::profiler()->stopRecording();
		return $body;
	}

	/**
	 * Get the URLs (including previews) of the hidden images
	 *
	 * @param PostMedias $PostMedias
	 * @return string[]
	 */
	private static function getHiddenImageUrls(PostMedias $PostMedias): array
	{
		$urls = [];
		/** @var PostMedia $PostMedia */
		foreach ($PostMedias as $PostMedia) {
			if ($PostMedia->type !== PostMedia::TYPE_IMAGE) {
				continue;
			}
			$urls[] = (string) $PostMedia->url;
			if ($PostMedia->preview) {
				$urls[] = (string) $PostMedia->preview;
			}
		}
		return $urls;
	}

	/**
	 * Move external audio and video to the non-visual attachments when the viewer doesn't want external media to be embedded
	 *
	 * Videos that are provided with an external player (mostly from Peertube) are replaced by a link card for the video page.
	 * This card is returned in the additional key "card".
	 *
	 * @param PostMedias[] $attachments Split attachments of the post
	 * @param array        $item        Post, media that its body contains isn't shown as attachment
	 * @param int          $uid
	 * @return PostMedias[] Modified attachments
	 */
	private static function moveExternalMedia(array $attachments, array $item, int $uid): array
	{
		$body       = (string) $item['body'];
		$visual     = new PostMedias();
		$additional = new PostMedias();
		$card       = null;

		/** @var PostMedia $PostMedia */
		foreach ($attachments['visual'] as $PostMedia) {
			if (!$PostMedia->isPlayable() || DI::postMediaRepository()->mayEmbedUrl($uid, (string) $PostMedia->url)) {
				$visual[] = $PostMedia;
				continue;
			}

			if (self::containsLink($body, (string) $PostMedia->url, $PostMedia->type) || self::containsEmbed($body, (string) $PostMedia->url)) {
				continue;
			}

			$video_card = DI::postMediaRepository()->getVideoCard($PostMedia, $attachments['link'], $item);
			if ($video_card) {
				$card ??= $video_card;
			} else {
				$additional[] = $PostMedia;
			}
		}

		foreach ($attachments['additional'] as $PostMedia) {
			if ($card && in_array($PostMedia->type, [PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS, PostMedia::TYPE_TORRENT]) && !DI::baseUrl()->isLocalUrl((string) $PostMedia->url)) {
				continue;
			}
			$additional[] = $PostMedia;
		}

		$attachments['visual']     = $visual;
		$attachments['additional'] = $additional;

		if ($card) {
			$attachments['card'] = new PostMedias([$card]);
		}

		return $attachments;
	}

	/**
	 * Add visual attachments to the content
	 *
	 * @param PostMedias $PostMedias
	 * @param array      $item
	 * @param string     $content
	 * @param bool       $shared
	 * @param int        $uid
	 * @return string modified content
	 * @throws ServiceUnavailableException
	 */
	private static function addVisualAttachments(PostMedias $PostMedias, array $item, string $content, bool $shared, int $uid): string
	{
		DI::profiler()->startRecording('rendering');
		$leading  = '';
		$trailing = '';
		$images   = new PostMedias();

		// @todo In the future we should make a single for the template engine with all media in it. This allows more flexibilty.
		/** @var PostMedia $PostMedia */
		foreach ($PostMedias as $PostMedia) {
			if (self::containsLink($item['body'], $PostMedia->preview ?? $PostMedia->url, $PostMedia->type) || self::containsEmbed($item['body'], $PostMedia->url)) {
				continue;
			}

			if ($PostMedia->mimetype->type == 'image' || $PostMedia->preview) {
				$preview_size = Proxy::SIZE_MEDIUM;
				$preview_url  = DI::baseUrl() . $PostMedia->getPreviewPath($preview_size);
			} else {
				$preview_size = 0;
				$preview_url  = '';
			}

			if ($preview_url && self::containsLink($item['body'], $preview_url)) {
				continue;
			}

			if (in_array($PostMedia->type, [PostMedia::TYPE_VIDEO, PostMedia::TYPE_HLS])) {
				$media = DI::postMediaRepository()->getVideoAttachment($PostMedia, $uid);
				if (($item['post-type'] ?? null) == Item::PT_VIDEO) {
					$leading .= $media;
				} else {
					$trailing .= $media;
				}
			} elseif ($PostMedia->type == PostMedia::TYPE_AUDIO) {
				$media = DI::postMediaRepository()->getAudioAttachment($PostMedia, $uid);
				if (($item['post-type'] ?? null) == Item::PT_AUDIO) {
					$leading .= $media;
				} else {
					$trailing .= $media;
				}
			} elseif ($PostMedia->type == PostMedia::TYPE_IMAGE) {
				$src_url = DI::baseUrl() . $PostMedia->getPhotoPath();
				if (self::containsLink($item['body'], $src_url)) {
					continue;
				}

				if (empty($PostMedia->description) && DI::pConfig()->get($uid, 'accessibility', 'hide_empty_descriptions')) {
					continue;
				}
				$images[] = $PostMedia->withUrl(new Uri($src_url))->withPreview(new Uri($preview_url), $preview_size);
			}
		}

		$media = Image::getBodyAttachHtml($images);

		// On Diaspora posts the attached pictures are leading
		if ($item['network'] == Protocol::DIASPORA) {
			$leading .= $media;
		} else {
			$trailing .= $media;
		}

		if ($shared) {
			$content = str_replace(BBCode::TOP_ANCHOR, '<div class="body-attach">' . $leading . '</div>' . BBCode::TOP_ANCHOR, $content);
			$content = str_replace(BBCode::BOTTOM_ANCHOR, '<div class="body-attach">' . $trailing . '</div>' . BBCode::BOTTOM_ANCHOR, $content);
		} else {
			if ($leading != '') {
				$content = '<div class="body-attach">' . $leading . '</div>' . $content;
			}

			if ($trailing != '') {
				$content .= '<div class="body-attach">' . $trailing . '</div>';
			}
		}

		DI::profiler()->stopRecording();
		return $content;
	}

	/**
	 * Add link attachment to the content
	 *
	 * @param int          $uriid
	 * @param PostMedias[] $attachments
	 * @param string       $body
	 * @param string       $content
	 * @param bool         $shared
	 * @param array        $ignore_links A list of URLs to ignore
	 * @param int          $uid
	 * @param array        $item
	 * @return string modified content
	 * @throws InternalServerErrorException
	 * @throws ServiceUnavailableException
	 */
	private static function addLinkAttachment(int $uriid, array $attachments, string $body, string $content, bool $shared, array $ignore_links, int $uid, array $item): string
	{
		DI::profiler()->startRecording('rendering');
		// Don't show a preview when there is a visual attachment (audio or video)
		$types     = $attachments['visual']->column('type');
		$preview   = !in_array(PostMedia::TYPE_IMAGE, $types) && !in_array(PostMedia::TYPE_VIDEO, $types);
		$has_media = in_array($item['post-type'] ?? null, [Item::PT_AUDIO, Item::PT_VIDEO]);

		/** @var ?PostMedia $attachment */
		$attachment = null;

		/** @var PostMedia $PostMedia */
		foreach ($attachments['link'] as $PostMedia) {
			$found = false;
			foreach ($ignore_links as $ignore_link) {
				if (Strings::compareLink($PostMedia->url, $ignore_link)) {
					$found = true;
				}
			}
			// @todo Judge between the links to use the one with most information
			if (!$found && (empty($attachment) || $PostMedia->authorName
				|| (!$attachment->name && $PostMedia->name)
				|| (!$attachment->description && $PostMedia->description)
				|| (!$attachment->preview && $PostMedia->preview))) {
				$attachment = $PostMedia;
			}
		}

		if (!empty($attachments['card'])) {
			$attachment = $attachments['card'][0];
			$has_media  = false;
		}

		if (!isset($attachment) && preg_match("/.*(\[attachment.*?\].*?\[\/attachment\]).*/ism", $body, $match)) {
			$attachment = DI::postMediaFactory()->createFromAttachment(BBCode::getAttachmentData($match[1]), $uriid);
		}

		DI::profiler()->stopRecording();

		if (isset($attachment) && !in_array(strtolower((string) $attachment->url), $ignore_links)) {
			if (isset($attachment->description) || isset($attachment->preview) || (isset($attachment->name) && !Strings::compareLink($attachment->name, $attachment->url))) {
				// @todo Use a template
				$preview_mode = DI::pConfig()->get($uid, 'system', 'preview_mode', BBCode::PREVIEW_AUTO);
				if ($uid == 0 || !$preview) {
					$preview_mode = BBCode::PREVIEW_NO_IMAGE;
				} elseif ($preview_mode == BBCode::PREVIEW_AUTO) {
					$preview_mode = $attachment->isArticle() ? BBCode::PREVIEW_SMALL : BBCode::PREVIEW_LARGE;
				}
				$may_embed = DI::postMediaRepository()->mayEmbedMedia($uid, $attachment);
				if (!$has_media && $preview_mode != BBCode::PREVIEW_NONE && (!$may_embed || !self::containsEmbed($body, $attachment->url))) {
					$rendered = BBCode::convertAttachmentFromPostMedia($attachment, BBCode::INTERNAL, $uriid, $preview_mode, $uid != 0 && $may_embed, self::hideDescription($attachment, $content));
				} elseif (!self::containsLink($content, $attachment->url, PostMedia::TYPE_HTML)) {
					$rendered = Renderer::replaceMacros(Renderer::getMarkupTemplate('content/link.tpl'), [
						'$url'   => $attachment->url,
						'$title' => $attachment->name,
					]);
				} else {
					$rendered = '';
				}
			} elseif (!self::containsLink($content, $attachment->url, PostMedia::TYPE_HTML)) {
				$rendered = Renderer::replaceMacros(Renderer::getMarkupTemplate('content/link.tpl'), [
					'$url'   => $attachment->url,
					'$title' => $attachment->name,
				]);
			} else {
				return $content;
			}

			if ($shared) {
				return str_replace(BBCode::BOTTOM_ANCHOR, BBCode::BOTTOM_ANCHOR . $rendered, $content);
			} else {
				return $content . $rendered;
			}
		}
		return $content;
	}

	/**
	 * hide the description of the media if it is very similar to the content to avoid duplicate information.
	 *
	 * @param PostMedia $media
	 * @param string $content
	 * @return boolean
	 */
	private static function hideDescription(PostMedia $media, string $content): bool
	{
		if (!empty($media->description) && !empty($content)) {
			similar_text((string) $media->description, $content, $percent);
		} else {
			$percent = 0;
		}

		return (!empty($media->description) && (($media->name == $media->description) || ($percent > 95) || (str_contains($content, (string) $media->description))));
	}

	/**
	 * Add non-visual attachments to the content
	 *
	 * @param PostMedias $PostMedias
	 * @param array      $item
	 * @param string     $content
	 * @param int        $uid
	 * @return string modified content
	 * @throws InternalServerErrorException
	 * @throws \ImagickException
	 */
	private static function addNonVisualAttachments(PostMedias $PostMedias, array $item, string $content, int $uid): string
	{
		DI::profiler()->startRecording('rendering');
		$attachments = [];

		/** @var PostMedia $PostMedia */
		foreach ($PostMedias as $PostMedia) {
			if (!$PostMedia->isPlayable() && strpos((string) $item['body'], (string) $PostMedia->url)) {
				continue;
			}

			$author = [
				'uid'     => 0,
				'id'      => $item['author-id'],
				'network' => $item['author-network'],
				'url'     => $item['author-link'],
				'alias'   => $item['author-alias'],
			];
			$the_url = Contact::magicLinkByContact($author, $PostMedia->url);

			$attachments[] = DI::postMediaRepository()->getFileAttachmentData($PostMedia, $the_url, $uid);
		}

		if (!empty($attachments)) {
			$content .= Renderer::replaceMacros(Renderer::getMarkupTemplate('content/attachments.tpl'), [
				'$collapsible' => count($attachments) > 1,
				'$open'        => count($attachments) < self::ATTACHMENTS_COLLAPSED,
				'$summary'     => DI::l10n()->tt('%d attachment', '%d attachments', count($attachments)),
				'$attachments' => $attachments,
			]);
		}

		DI::profiler()->stopRecording();
		return $content;
	}

	/**
	 * Add hidden attachments message to the content
	 *
	 * @param PostMedias $PostMedias
	 * @param array      $item
	 * @param string     $content
	 * @return string modified content
	 */
	private static function addHiddenAttachments(PostMedias $PostMedias, array $item, string $content): string
	{
		if (count($PostMedias) == 0) {
			return $content;
		}


		$plink = self::getPlink($item);

		if (isset($plink['href']) && !DI::baseUrl()->isLocalUrl($plink['href'])) {
			$message = DI::l10n()->t('The media in this post is not displayed to visitors. To view it, please go to the <a href="%s">original post</a>.', $plink['href']);
		} else {
			$message = DI::l10n()->t('The media in this post is not displayed to visitors. To view it, please log in.');
		}

		$media = Renderer::replaceMacros(Renderer::getMarkupTemplate('content/hidden.tpl'), [
			'message' => $message,
		]);

		return $media . $content;
	}

	private static function addQuestions(array $item, string $content, int $uid): string
	{
		DI::profiler()->startRecording('rendering');
		if (!empty($item['question-id'])) {
			$question = [
				'id'       => $item['question-id'],
				'multiple' => $item['question-multiple'],
				'voters'   => $item['question-voters'],
				'endtime'  => $item['question-end-time'],
			];

			$isOpen   = empty($question['endtime']) || $question['endtime'] == DBA::NULL_DATETIME || $question['endtime'] > DateTimeFormat::utcNow();
			$authorId = $uid ? Contact::getPublicIdByUserId($uid) : 0;
			$hasVoted = $authorId ? DI::pollVoteRepository()->hasVoted($item['uri-id'], $authorId) : false;

			$hideTotals = $isOpen && !empty(Post\Question::getByURIId($item['uri-id'], ['hide-totals'])['hide-totals'])
				&& !($uid && Post::exists(['uri-id' => $item['uri-id'], 'uid' => $uid, 'origin' => true]));

			$options = Post\QuestionOption::getByURIId($item['uri-id']);
			foreach ($options as $key => $option) {
				if ($hideTotals) {
					$options[$key]['vote']    = $option['name'];
					$options[$key]['percent'] = 0;
				} elseif ($question['voters'] > 0) {
					$percent                  = $option['replies'] / $question['voters'] * 100;
					$options[$key]['vote']    = DI::l10n()->tt('%2$s (%3$d%%, %1$d vote)', '%2$s (%3$d%%, %1$d votes)', $option['replies'] ?? 0, $option['name'], round($percent, 1));
					$options[$key]['percent'] = round($percent, 1);
				} else {
					$options[$key]['vote']    = DI::l10n()->tt('%2$s (%1$d vote)', '%2$s (%1$d votes)', $option['replies'] ?? 0, $option['name']);
					$options[$key]['percent'] = 0;
				}
			}

			if (!empty($question['voters']) && !empty($question['endtime'])) {
				$summary = DI::l10n()->tt('%d voter. Poll end: %s', '%d voters. Poll end: %s', $question['voters'] ?? 0, DI::l10n()->relativeDateTime($question['endtime']));
			} elseif (!empty($question['voters'])) {
				$summary = DI::l10n()->tt('%d voter.', '%d voters.', $question['voters'] ?? 0);
			} elseif (!empty($question['endtime'])) {
				$summary = DI::l10n()->t('Poll end: %s', DI::l10n()->relativeDateTime($question['endtime']));
			} else {
				$summary = '';
			}

			if ($hideTotals) {
				$summary = trim($summary . ' ' . DI::l10n()->t('Results are shown when the poll ends.'));
			}

			$content .= Renderer::replaceMacros(Renderer::getMarkupTemplate('content/question.tpl'), [
				'$item_id'       => $item['id'] ?? 0,
				'$question'      => $question,
				'$options'       => $options,
				'$summary'       => $summary,
				'$can_vote'      => $uid && $isOpen && !$hasVoted,
				'$multiple'      => (bool) $question['multiple'],
				'$vote_label'    => DI::l10n()->t('Vote'),
				'$vote_recorded' => DI::l10n()->t('Your vote has been recorded.'),
				'$vote_failed'   => DI::l10n()->t('Your vote could not be recorded. Please try again.'),
				'$vote_legend'   => DI::l10n()->t('Poll options'),
				'$vote_token'    => $uid ? DI::formSecurityToken()->create(PollVoting::FORM_TOKEN) : '',
			]);
		}
		DI::profiler()->stopRecording();
		return $content;
	}

	/**
	 * get private link for item
	 *
	 * @param array $item
	 * @return boolean|array False if item has not plink, otherwise array('href'=>plink url, 'title'=>translated title)
	 * @throws \Exception
	 */
	public static function getPlink(array $item)
	{
		if ($item['network'] === Protocol::ATPROTO) {
			$plink = DI::atProtocol()->getPostLink($item['uri'], DI::userSession()->getLocalUserId()) ?: $item['plink'];
		} elseif (!empty($item['plink']) && Network::isValidHttpUrl($item['plink'])) {
			$plink = $item['plink'];
		} elseif (!empty($item['uri']) && Network::isValidHttpUrl($item['uri']) && !DI::baseUrl()->isLocalUrl($item['uri'])) {
			$plink = $item['uri'];
		}

		if (isset($item['owner-contact-type']) && isset($item['owner-network']) && ($item['owner-contact-type'] == Contact::TYPE_COMMUNITY) && ($item['owner-network'] == Protocol::DFRN)) {
			$contact = Contact::getById($item['owner-id'], ['baseurl']);
			if (!empty($contact['baseurl'])) {
				$plink = $contact['baseurl'] . '/display/' . $item['guid'];
			}
		}

		if (DI::userSession()->getLocalUserId()) {
			$ret = [
				'href'       => "display/" . $item['guid'],
				'orig'       => "display/" . $item['guid'],
				'title'      => DI::l10n()->t('View related post'),
				'orig_title' => DI::l10n()->t('View related post'),
			];

			if (!empty($plink) && ($item['private'] == self::PRIVATE)) {
				$author = [
					'uid'     => 0,
					'id'      => $item['author-id'],
					'network' => $item['author-network'],
					'url'     => $item['author-link'],
					'alias'   => $item['author-alias'],
				];
				$plink = Contact::magicLinkByContact($author, $plink);
			}

			if (!empty($plink)) {
				$ret['href']  = DI::baseUrl()->remove($plink);
				$ret['title'] = DI::l10n()->t('Link to source');
			}
		} elseif (!empty($plink) && ($item['private'] != self::PRIVATE)) {
			$ret = [
				'href'       => $plink,
				'orig'       => $plink,
				'title'      => DI::l10n()->t('Link to source'),
				'orig_title' => DI::l10n()->t('Link to source'),
			];
		} else {
			$ret = [];
		}

		return $ret;
	}

	/**
	 * Does the given uri-id belongs to a post that is sent as starting post to a group?
	 * This does apply to posts that are sent via ! and not in parallel to a group via @
	 *
	 * @param int $uri_id
	 *
	 * @return boolean "true" when it is a group post
	 */
	public static function isGroupPost(int $uri_id): bool
	{
		if (Post::exists(['private' => Item::PUBLIC, 'uri-id' => $uri_id])) {
			return false;
		}

		foreach (Tag::getByURIId($uri_id, [Tag::EXCLUSIVE_MENTION, Tag::AUDIENCE]) as $tag) {
			// @todo Possibly check for a public audience in the future, see https://socialhub.activitypub.rocks/t/fep-1b12-group-federation/2724
			// and https://codeberg.org/fediverse/fep/src/branch/main/feps/fep-1b12.md
			if (DBA::exists('contact', ['uid' => 0, 'nurl' => Strings::normaliseLink($tag['url']), 'contact-type' => Contact::TYPE_COMMUNITY])) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Search item id for given URI or plink
	 *
	 * @param string $uri
	 * @param integer $uid
	 *
	 * @return integer item id
	 * @deprecated 2026.11 - Use \Friendica\Post\LinkResolver::searchByLink() instead
	 * @see \Friendica\Post\LinkResolver::searchByLink()
	 */
	public static function searchByLink(string $uri, int $uid = 0): int
	{
		return DI::postLinkResolver()->searchByLink($uri, $uid);
	}

	/**
	 * Return the URI for a link to the post
	 *
	 * @param string $uri URI or link to post
	 *
	 * @return string URI
	 * @deprecated 2026.11 - Use \Friendica\Post\LinkResolver::getURIByLink() instead
	 * @see \Friendica\Post\LinkResolver::getURIByLink()
	 */
	public static function getURIByLink(string $uri): string
	{
		return DI::postLinkResolver()->getURIByLink($uri);
	}

	/**
	 * Fetches item for given URI or plink
	 *
	 * @param string $uri
	 * @param int    $uid
	 * @param int    $completion
	 * @param string $mimetype
	 *
	 * @return integer item id
	 * @deprecated 2026.11 - Use \Friendica\Protocol\PostFetcher::fetchByLink() instead
	 * @see \Friendica\Protocol\PostFetcher::fetchByLink()
	 */
	public static function fetchByLink(string $uri, int $uid = 0, int $completion = ActivityPub\Receiver::COMPLETION_MANUAL, string $mimetype = ''): int
	{
		return DI::postFetcher()->fetchByLink($uri, $uid, $completion, $mimetype);
	}

	/**
	 * Fetch the uri-id of a quoted post by searching for data in the body or attached media
	 *
	 * @param string $body   The body of the
	 * @param int    $uid    The id of the user
	 * @return integer
	 * @deprecated 2026.11 - Use \Friendica\Protocol\PostFetcher::getQuoteUriId() instead
	 * @see \Friendica\Protocol\PostFetcher::getQuoteUriId()
	 */
	public static function getQuoteUriId(string $body, int $uid = 0): int
	{
		return DI::postFetcher()->getQuoteUriId($body, $uid);
	}

	public static function incrementInbound(string $network)
	{
		$packets = (int) (DI::keyValue()->get('stats_packets_inbound_' . $network) ?? 0);
		if ($packets >= PHP_INT_MAX) {
			$packets = 0;
		}
		DI::keyValue()->set('stats_packets_inbound_' . $network, $packets + 1);
	}

	public static function incrementOutbound(string $network)
	{
		$packets = (int) (DI::keyValue()->get('stats_packets_outbound_' . $network) ?? 0);
		if ($packets >= PHP_INT_MAX) {
			$packets = 0;
		}
		DI::keyValue()->set('stats_packets_outbound_' . $network, $packets + 1);
	}
}
