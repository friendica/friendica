<?php

/**
 * Copyright (C) 2010-2026, the Friendica project
 * SPDX-FileCopyrightText: 2010-2026 the Friendica project
 *
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 */

namespace Friendica\Delivery\Protocol\ATProtocol;

use Friendica\Base\App\BaseURL;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Database\Database;
use Friendica\Base\Database\DBA;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Post\Conversation;
use Friendica\Domain\Post\Item;
use Friendica\Domain\Post\ItemURI;
use Friendica\Domain\Post\Post;
use Friendica\Domain\Post\Tag;
use Friendica\Domain\Post\Deletion;
use Friendica\Base\Activity\Activity;
use Friendica\Delivery\Protocol\ATProtocol;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Strings;
use Psr\Log\LoggerInterface;
use stdClass;
use Friendica\Domain\Post\Entity\PostMedia;
use Friendica\Feature\Reaction\Collection;
use Friendica\Domain\Post\Media;
use Friendica\Domain\Contact\UserContact;

/**
 * Class to process AT protocol messages
 */
class Processor
{
	/**
	 * Processor constructor.
	 *
	 * @param Database $db
	 * @param LoggerInterface $logger
	 * @param BaseURL $baseURL
	 * @param ATProtocol $atprotocol
	 * @param Actor $actor
	 */
	public function __construct(private readonly Database $db, private readonly LoggerInterface $logger, private readonly BaseURL $baseURL, private readonly ATProtocol $atprotocol, private readonly Actor $actor, private readonly Deletion $deletion) {}

	/**
	 * Process account events and update contact archive state.
	 *
	 * @param stdClass $data
	 * @return void
	 */
	public function processAccount(stdClass $data)
	{
		$fields = [
			'archive' => !$data->account->active,
			'failed'  => !$data->account->active,
			'updated' => DateTimeFormat::utc($data->account->time, DateTimeFormat::MYSQL),
		];

		$this->logger->notice('Process account', ['did' => $data->identity->did, 'fields' => $fields]);

		Contact::update($fields, ['nurl' => $data->identity->did, 'network' => Protocol::ATPROTO]);
	}

	/**
	 * Process identity events and update contact aliases.
	 *
	 * @param stdClass $data
	 * @return void
	 */
	public function processIdentity(stdClass $data)
	{
		if (!isset($data->identity->handle)) {
			$this->logger->warning('No handle provided', ['data' => $data]);
			return;
		}

		$fields = [
			'alias'   => $this->actor->getProfileLink($data->identity->did),
			'nick'    => $data->identity->handle,
			'addr'    => $data->identity->handle,
			'updated' => DateTimeFormat::utc($data->identity->time, DateTimeFormat::MYSQL),
		];

		$this->logger->notice('Process identity', ['did' => $data->identity->did, 'fields' => $fields]);

		Contact::update($fields, ['nurl' => $data->identity->did, 'network' => Protocol::ATPROTO]);
	}

	/**
	 * Apply block or unblock events for local users.
	 *
	 * @param stdClass $data
	 * @param int $uid
	 * @return void
	 */
	public function performBlocks(stdClass $data, int $uid)
	{
		if (!$uid) {
			$this->logger->info('Not a block from a local user');
			return;
		}

		if (empty($data->commit->record->subject)) {
			$this->logger->info('No subject in data', ['data' => $data]);
			return;
		}

		$contact = Contact::selectFirst(['id'], ['nurl' => $data->commit->record->subject, 'uid' => 0]);
		if (empty($contact['id'])) {
			$this->logger->info('Contact not found', ['did' => $data->commit->record->subject]);
			return;
		}

		// @todo unblock doesn't provide a subject. We will only arrive here, wenn the operation is "create".
		UserContact::setBlocked($contact['id'], $uid, ($data->commit->operation == 'create'), true);
		$this->logger->info('Contact blocked', ['id' => $contact['id'], 'did' => $data->commit->record->subject, 'uid' => $uid]);
	}

	/**
	 * Update the featured post of a contact according to the pinned post of its profile.
	 *
	 * @param string        $did    DID of the profile owner
	 * @param stdClass|null $pinned Strong reference (uri, cid) of the pinned post, "null" if no post is pinned
	 * @return void
	 */
	public function updatePinnedPost(string $did, ?stdClass $pinned): void
	{
		$contact = Contact::selectFirst(['id'], ['nurl' => $did, 'network' => Protocol::ATPROTO, 'uid' => 0]);
		if (empty($contact['id'])) {
			$this->logger->info('Contact not found', ['did' => $did]);
			return;
		}

		$old_featured = array_column(Collection::selectToArrayForContact($contact['id'], Collection::FEATURED, ['uri-id']), 'uri-id');
		$featured     = 0;

		if (is_string($pinned->uri ?? null) && is_string($pinned->cid ?? null)) {
			$parts = $this->atprotocol->getUriObject($pinned->uri);
			if (empty($parts) || ($parts->repo !== $did)) {
				$this->logger->notice('Pinned post is not a post of the profile owner', ['did' => $did, 'uri' => $pinned->uri]);
			} else {
				$uri  = $this->fetchMissingPost($this->getUri($pinned), 0, Item::PR_FETCHED, $contact['id'], 0);
				$post = Post::selectFirst(['uri-id', 'author-id'], ['uri' => $uri, 'uid' => 0]);
				if (!empty($post['uri-id']) && ($post['author-id'] == $contact['id'])) {
					$featured = $post['uri-id'];
					Collection::add($featured, Collection::FEATURED, $post['author-id']);
					$this->logger->debug('Pinned post stored', ['did' => $did, 'uri-id' => $featured]);
				} else {
					$this->logger->notice('Pinned post could not be stored', ['did' => $did, 'uri' => $pinned->uri]);
				}
			}
		}

		foreach ($old_featured as $uri_id) {
			if ($uri_id != $featured) {
				Collection::remove($uri_id, Collection::FEATURED);
				$this->logger->debug('Removed no longer pinned post', ['did' => $did, 'uri-id' => $uri_id]);
			}
		}
	}

	/**
	 * Delete an existing record identified by DID, collection and rkey.
	 *
	 * @param stdClass $data
	 * @return void
	 */
	public function deleteRecord(stdClass $data)
	{
		$uri     = 'at://' . $data->did . '/' . $data->commit->collection . '/' . $data->commit->rkey;
		$itemuri = $this->db->selectFirst('item-uri', ['id'], ["`uri` LIKE ?", $uri . ':%']);
		if (empty($itemuri['id'])) {
			$this->logger->info('URI not found', ['url' => $uri]);
			return;
		}

		$condition = ['uri-id' => $itemuri['id'], 'author-link' => $data->did, 'network' => Protocol::ATPROTO];
		if (!Post::exists($condition)) {
			$this->logger->info('Record not found', $condition);
			return;
		}
		$this->deletion->markForDeletion($condition);
		$this->logger->info('Record deleted', $condition);
	}

	/**
	 * Create a post from Jetstream data
	 *
	 * @param stdClass $data
	 * @param array $uids
	 * @param boolean $dont_fetch
	 * @return void
	 */
	public function createPost(stdClass $data, array $uids, bool $dont_fetch)
	{
		$parent = '';

		if (!empty($data->commit->record->reply)) {
			$root   = $this->getUri($data->commit->record->reply->root);
			$parent = $this->getUri($data->commit->record->reply->parent);
			$uids   = $this->getPostUids($root, true);
			if (!$uids) {
				$this->logger->debug('Comment is not imported since the root post is not found.', ['root' => $root, 'parent' => $parent]);
				return;
			}
			if ($dont_fetch && !$this->getPostUids($parent, false)) {
				$this->logger->debug('Comment is not imported since the parent post is not found.', ['root' => $root, 'parent' => $parent]);
				return;
			}
		}

		foreach ($uids as $uid) {
			$item = [];
			$item = $this->getHeaderFromJetstream($data, $uid);
			if (empty($item)) {
				continue;
			}

			if (!empty($root)) {
				$item['parent-uri'] = $root;
				$item['thr-parent'] = $this->fetchMissingPost($parent, $uid, Item::PR_FETCHED, $item['contact-id'], 0, $parent, !$dont_fetch, Conversation::PARCEL_JETSTREAM);
				$item['gravity']    = Item::GRAVITY_COMMENT;
			} else {
				$item['gravity'] = Item::GRAVITY_PARENT;
			}

			$item['body']                  = $this->parseFacets($data->commit->record, $item['uri-id']);
			$item['transmitted-languages'] = $data->commit->record->langs ?? [];

			if (!empty($data->commit->record->embed)) {
				if (empty($post)) {
					$uri  = 'at://' . $data->did . '/' . $data->commit->collection . '/' . $data->commit->rkey;
					$post = $this->atprotocol->XRPCGet('app.bsky.feed.getPostThread', ['uri' => $uri], 0);
					if (empty($post->thread->post->embed)) {
						$this->logger->notice('Post was not fetched', ['uri' => $uri, 'post' => $post]);
						return;
					}
				}
				$item['source'] = json_encode($post);
				$item           = $this->addMedia($post->thread->post->embed, $item, Conversation::PARCEL_JETSTREAM, 0);
			}

			$id = Item::insert($item);

			if ($id) {
				$this->logger->info('Post inserted', ['id' => $id, 'guid' => $item['guid']]);
			} elseif (Post::exists(['uid' => $uid, 'uri-id' => $item['uri-id']])) {
				$this->logger->notice('Post was found', ['guid' => $item['guid'], 'uri' => $item['uri']]);
			} else {
				$this->logger->warning('Post was not inserted', ['guid' => $item['guid'], 'uri' => $item['uri']]);
			}
		}
	}

	/**
	 * Create repost activity items from Jetstream data.
	 *
	 * @param stdClass $data
	 * @param array $uids
	 * @param bool $dont_fetch
	 * @return void
	 */
	public function createRepost(stdClass $data, array $uids, bool $dont_fetch)
	{
		if ($dont_fetch && !$this->getPostUids($this->getUri($data->commit->record->subject), true)) {
			$this->logger->debug('Repost is not imported since the subject is not found.', ['subject' => $this->getUri($data->commit->record->subject)]);
			return;
		}

		foreach ($uids as $uid) {
			$item = $this->getHeaderFromJetstream($data, $uid);
			if (empty($item)) {
				continue;
			}

			$item['gravity']    = Item::GRAVITY_ACTIVITY;
			$item['body']       = $item['verb'] = Activity::ANNOUNCE;
			$item['thr-parent'] = $this->getUri($data->commit->record->subject);
			$item['thr-parent'] = $this->fetchMissingPost($item['thr-parent'], 0, Item::PR_FETCHED, $item['contact-id'], 0, $item['thr-parent'], false, Conversation::PARCEL_JETSTREAM);

			if (!Post::exists(['uri' => $item['thr-parent'], 'uid' => [0, $uid]])) {
				$this->logger->warning('Thread parent does not exist', ['uid' => $uid, 'thr-parent' => $item['thr-parent']]);
			}

			// The bluesky addon imports reposts as well, so the same repost can already exist under a different URI.
			if (Post::exists(['uid' => $uid, 'thr-parent' => $item['thr-parent'], 'verb' => Activity::ANNOUNCE, 'contact-id' => $item['contact-id']])) {
				$this->logger->notice('Repost of the author for this post already exists', ['uri' => $item['uri'], 'thr-parent' => $item['thr-parent'], 'uid' => $uid]);
				continue;
			}
			$id = Item::insert($item);

			if ($id) {
				$this->logger->info('Repost inserted', ['id' => $id]);
			} elseif (Post::exists(['uid' => $item['uid'], 'uri-id' => $item['uri-id']])) {
				$this->logger->notice('Repost was found', ['uri' => $item['uri']]);
			} else {
				$this->logger->warning('Repost was not inserted', ['uri' => $item['uri']]);
			}
		}
	}

	/**
	 * Create like activity items for existing posts.
	 *
	 * @param stdClass $data
	 * @return void
	 */
	public function createLike(stdClass $data)
	{
		$uids = $this->getPostUids($this->getUri($data->commit->record->subject), false);
		if (!$uids) {
			$this->logger->debug('Like is not imported since the subject is not found.', ['subject' => $this->getUri($data->commit->record->subject)]);
			return;
		}
		foreach ($uids as $uid) {
			$parent = $this->getPostUri($this->getUri($data->commit->record->subject), $uid);
			if (!$parent) {
				$this->logger->debug('Parent for like does not exist. Like will not be inserted.', ['uid' => $uid, 'uri' => $parent]);
				continue;
			}
			$item = $this->getHeaderFromJetstream($data, $uid);
			if (empty($item)) {
				continue;
			}

			$item['gravity']    = Item::GRAVITY_ACTIVITY;
			$item['body']       = $item['verb'] = Activity::LIKE;
			$item['thr-parent'] = $parent;

			$id = Item::insert($item);

			if ($id) {
				$this->logger->info('Like inserted', ['id' => $id]);
			} elseif (Post::exists(['uid' => $uid, 'uri-id' => $item['uri-id']])) {
				$this->logger->notice('Like was found', ['uri' => $item['uri']]);
			} else {
				$this->logger->warning('Like was not inserted', ['uri' => $item['uri']]);
			}
		}
	}

	/**
	 * Determine whether a follow-delete event targets a local account.
	 *
	 * @param stdClass $data
	 * @param array $self
	 * @return bool
	 */
	public function deleteFollow(stdClass $data, array $self): bool
	{
		return !empty($self[$data->did]);
	}

	/**
	 * Create follow relationships for local users based on follow events.
	 *
	 * @param stdClass $data
	 * @param array $self
	 * @return bool
	 */
	public function createFollow(stdClass $data, array $self): bool
	{
		if (!empty($self[$data->did])) {
			$uid    = $self[$data->did];
			$target = $data->commit->record->subject;
			$rel    = Contact::SHARING;
			$this->logger->debug('Follow by a local user', ['uid' => $uid, 'following' => $target]);
		} elseif (!empty($self[$data->commit->record->subject])) {
			$uid    = $self[$data->commit->record->subject];
			$target = $data->did;
			$rel    = Contact::FOLLOWER;
			$this->logger->debug('New follower for a local user', ['uid' => $uid, 'follower' => $target]);
		} else {
			$this->logger->debug('No local part', ['did' => $data->did, 'target' => $data->commit->record->subject]);
			return false;
		}
		$contact = $this->actor->getContactByDID($target, $uid, $uid);
		if (empty($contact)) {
			$this->logger->notice('Contact not found', ['uid' => $uid, 'target' => $target]);
			return false;
		}
		Contact::update(['rel' => $rel | $contact['rel']], ['id' => $contact['id']]);
		return true;
	}

	/**
	 * Import a post and related metadata into Friendica.
	 *
	 * @param stdClass $post
	 * @param int $uid
	 * @param int $post_reason
	 * @param int $causer
	 * @param int $level
	 * @param int $protocol
	 * @return int
	 */
	public function processPost(stdClass $post, int $uid, int $post_reason, int $causer, int $level, int $protocol): int
	{
		$uri = $this->getUri($post);

		if ($uri_id = $this->fetchUriId($uri, $uid)) {
			return $uri_id;
		}

		if (empty($post->record)) {
			$this->logger->debug('Invalid post', ['uri' => $uri]);
			return 0;
		}

		$this->logger->debug('Importing post', ['uid' => $uid, 'indexedAt' => $post->indexedAt, 'uri' => $post->uri, 'cid' => $post->cid, 'root' => $post->record->reply->root ?? '']);

		$item = $this->getHeaderFromPost($post, $uri, $uid, $protocol);
		if (empty($item)) {
			return 0;
		}

		if (isset($post->record->reply->root)) {
			$root   = $this->getUri($post->record->reply->root);
			$parent = $this->getPostUri($root, $uid);
			if (!$parent) {
				$parent = $this->fetchMissingPost($root, $uid, Item::PR_COMPLETION, $item['contact-id'], $level, '', false, $protocol);
			}
			if (!$parent) {
				$this->logger->warning('Root post could not be fetched', ['uri' => $uri, 'root' => $root]);
				return 0;
			}
		}

		$item = $this->getContent($item, $post->record, $uri, $uid);
		if (empty($item)) {
			return 0;
		}

		if (!empty($post->embed)) {
			$item = $this->addMedia($post->embed, $item, $protocol, $level);
		}

		$item['restrictions'] = $this->getRestrictionsForUser($post, $item, $post_reason);

		if (empty($item['post-reason'])) {
			$item['post-reason'] = $post_reason;
		}

		if ($causer != 0) {
			$item['causer-id'] = $causer;
		}

		$id = Item::insert($item);

		if ($id) {
			$this->logger->info('Fetched post inserted', ['id' => $id, 'guid' => $item['guid']]);
		} elseif (Post::exists(['uid' => $uid, 'uri-id' => $item['uri-id']])) {
			$this->logger->notice('Fetched post was found', ['guid' => $item['guid'], 'uri' => $item['uri']]);
		} else {
			$this->logger->warning('Fetched post was not inserted', ['guid' => $item['guid'], 'uri' => $item['uri']]);
		}

		return $this->fetchUriId($uri, $uid);
	}

	/**
	 * Build the common item header from a Jetstream payload.
	 *
	 * @param stdClass $data
	 * @param int $uid
	 * @param int $protocol
	 * @return array
	 */
	private function getHeaderFromJetstream(stdClass $data, int $uid, int $protocol = Conversation::PARCEL_JETSTREAM): array
	{
		$contact = $this->actor->getContactByDID($data->did, $uid, 0, true);
		if (empty($contact)) {
			$this->logger->info('Contact not found for user', ['did' => $data->did, 'uid' => $uid]);
			return [];
		}

		$item = [
			'network'       => Protocol::ATPROTO,
			'protocol'      => $protocol,
			'uid'           => $uid,
			'wall'          => false,
			'uri'           => 'at://' . $data->did . '/' . $data->commit->collection . '/' . $data->commit->rkey . ':' . $data->commit->cid,
			'guid'          => $data->commit->cid,
			'created'       => DateTimeFormat::utc($data->commit->record->createdAt, DateTimeFormat::MYSQL),
			'private'       => Item::UNLISTED,
			'verb'          => Activity::POST,
			'contact-id'    => $contact['id'],
			'author-name'   => $contact['name'],
			'author-link'   => $contact['url'],
			'author-avatar' => $contact['avatar'],
			'owner-name'    => $contact['name'],
			'owner-link'    => $contact['url'],
			'owner-avatar'  => $contact['avatar'],
			'source'        => json_encode($data),
		];

		$item['plink'] = $this->atprotocol->getPostLink($item['uri']);

		if ((time() - strtotime($item['created'])) > 600) {
			$item['received'] = $item['created'];
		}

		if ($this->postExists($item['uri'], [$uid])) {
			$this->logger->info('Post already exists for user', ['uri' => $item['uri'], 'uid' => $uid]);
			return [];
		}

		$account          = Contact::selectAccountUserById($contact['id'], ['pid']);
		$item['owner-id'] = $item['author-id'] = $account['pid'];
		$item['uri-id']   = ItemURI::insert(['uri' => $item['uri'], 'guid' => $item['guid']]);

		if (in_array($contact['rel'], [Contact::SHARING, Contact::FRIEND])) {
			$item['post-reason'] = Item::PR_FOLLOWER;
		}

		if (!empty($data->commit->record->labels)) {
			foreach ($data->commit->record->labels as $label) {
				// Only flag posts as sensitive based on labels that had been provided by the author.
				// When "ver" is set to "1" it was flagged by some automated process.
				if (empty($label->ver)) {
					$item['sensitive']       = true;
					$item['content-warning'] = $label->val ?? '';
					$this->logger->debug('Sensitive content', ['uri-id' => $item['uri-id'], 'label' => $label]);
				}
			}
		}

		return $item;
	}

	/**
	 * Build the common item header from a fetched ATProto post.
	 *
	 * @param stdClass $post
	 * @param string $uri
	 * @param int $uid
	 * @param int $protocol
	 * @return array
	 */
	public function getHeaderFromPost(stdClass $post, string $uri, int $uid, int $protocol): array
	{
		$parts = $this->getUriParts($uri);
		if (empty($post->author) || empty($post->cid) || empty($parts->rkey)) {
			return [];
		}
		$contact = $this->actor->getContactByDID($post->author->did, $uid, 0, true);
		if (empty($contact)) {
			$this->logger->info('Contact not found for user', ['did' => $post->author->did, 'uid' => $uid]);
			return [];
		}

		$item = [
			'network'       => Protocol::ATPROTO,
			'protocol'      => $protocol,
			'uid'           => $uid,
			'wall'          => false,
			'uri'           => $uri,
			'guid'          => $post->cid,
			'received'      => DateTimeFormat::utc($post->indexedAt, DateTimeFormat::MYSQL),
			'private'       => Item::UNLISTED,
			'verb'          => Activity::POST,
			'contact-id'    => $contact['id'],
			'author-name'   => $contact['name'],
			'author-link'   => $contact['url'],
			'author-avatar' => $contact['avatar'],
			'owner-name'    => $contact['name'],
			'owner-link'    => $contact['url'],
			'owner-avatar'  => $contact['avatar'],
			'plink'         => $contact['alias'] . '/post/' . $parts->rkey,
			'source'        => json_encode($post),
		];

		if ($this->postExists($item['uri'], [$uid])) {
			$this->logger->info('Post already exists for user', ['uri' => $item['uri'], 'uid' => $uid]);
			return [];
		}

		$account = Contact::selectAccountUserById($contact['id'], ['pid']);

		$item['owner-id'] = $item['author-id'] = $account['pid'];
		$item['uri-id']   = ItemURI::getIdByURI($uri);

		if (in_array($contact['rel'], [Contact::SHARING, Contact::FRIEND])) {
			$item['post-reason'] = Item::PR_FOLLOWER;
		}

		if (!empty($post->labels)) {
			foreach ($post->labels as $label) {
				// Only flag posts as sensitive based on labels that had been provided by the author.
				// When "ver" is set to "1" it was flagged by some automated process.
				if (empty($label->ver)) {
					$item['sensitive']       = true;
					$item['content-warning'] = $label->val ?? '';
					$this->logger->debug('Sensitive content', ['uri-id' => $item['uri-id'], 'label' => $label]);
				}
			}
		}

		return $item;
	}

	/**
	 * Fill an item with body, parent linkage and language metadata.
	 *
	 * @param array $item
	 * @param stdClass $record
	 * @param string $uri
	 * @param int $uid
	 * @return array
	 */
	private function getContent(array $item, stdClass $record, string $uri, int $uid): array
	{
		if (empty($item)) {
			return [];
		}

		if (!empty($record->reply)) {
			$item['parent-uri'] = $this->getUri($record->reply->root);
			if ($item['parent-uri'] != $uri) {
				$item['parent-uri'] = $this->getPostUri($item['parent-uri'], $uid);
				if (empty($item['parent-uri'])) {
					$this->logger->notice('Parent-uri not found', ['uri' => $this->getUri($record->reply->root)]);
					return [];
				}
			}

			$item['thr-parent'] = $this->getUri($record->reply->parent);
			if (!in_array($item['thr-parent'], [$uri, $item['parent-uri']])) {
				$item['thr-parent'] = $this->getPostUri($item['thr-parent'], $uid) ?: $item['thr-parent'];
			}
		}

		$item['body']                  = $this->parseFacets($record, $item['uri-id']);
		$item['created']               = DateTimeFormat::utc($record->createdAt, DateTimeFormat::MYSQL);
		$item['transmitted-languages'] = $record->langs ?? [];

		return $item;
	}

	/**
	 * Convert ATProto facets to BBCode links and store hashtags.
	 *
	 * Besides the tag facets this also stores the additional tags of the record, which don't appear in the text.
	 *
	 * @param stdClass $record
	 * @param int $uri_id
	 * @return string
	 */
	private function parseFacets(stdClass $record, int $uri_id): string
	{
		$text = $record->text ?? '';

		foreach ($record->tags ?? [] as $tag) {
			if (is_string($tag)) {
				Tag::store($uri_id, Tag::HASHTAG, $tag);
			}
		}

		if (empty($record->facets)) {
			return $text;
		}

		$facets = [];
		foreach ($record->facets as $facet) {
			$facets[$facet->index->byteStart] = $facet;
		}
		krsort($facets);

		foreach ($facets as $facet) {
			$prefix   = substr((string) $text, 0, $facet->index->byteStart);
			$linktext = substr((string) $text, $facet->index->byteStart, $facet->index->byteEnd - $facet->index->byteStart);
			$suffix   = substr((string) $text, $facet->index->byteEnd);

			$url  = '';
			$type = '$type';
			foreach ($facet->features as $feature) {

				switch ($feature->$type) {
					case 'app.bsky.richtext.facet#link':
						$url = $feature->uri;
						break;

					case 'app.bsky.richtext.facet#mention':
						$url = $feature->did;
						if (str_starts_with($linktext, '@')) {
							$prefix .= '@';
							$linktext = substr($linktext, 1);
						}
						break;

					case 'app.bsky.richtext.facet#tag':
						Tag::store($uri_id, Tag::HASHTAG, $feature->tag);
						$url      = $this->baseURL . '/search?tag=' . urlencode((string) $feature->tag);
						$linktext = '#' . $feature->tag;
						break;

					default:
						$this->logger->notice('Unhandled feature type', ['type' => $feature->$type, 'feature' => $feature, 'record' => $record]);
						break;
				}
			}
			if (!empty($url)) {
				$text = $prefix . '[url=' . $url . ']' . $linktext . '[/url]' . $suffix;
			}
		}
		return $text;
	}

	/**
	 * Add media and quoted-post references from an embed payload.
	 *
	 * @param stdClass $embed
	 * @param array $item
	 * @param int $protocol
	 * @param int $level
	 * @return array
	 */
	private function addMedia(stdClass $embed, array $item, int $protocol, int $level): array
	{
		$type = '$type';
		switch ($embed->$type) {
			case 'app.bsky.embed.images#view':
				foreach ($embed->images as $image) {
					$media = [
						'uri-id'      => $item['uri-id'],
						'type'        => PostMedia::TYPE_IMAGE,
						'url'         => $image->fullsize,
						'preview'     => $image->thumb,
						'description' => $image->alt,
						'height'      => $image->aspectRatio->height ?? null,
						'width'       => $image->aspectRatio->width  ?? null,
					];
					Media::insert($media);
				}
				break;

			case 'app.bsky.embed.video#view':
				$media = [
					'uri-id'      => $item['uri-id'],
					'type'        => PostMedia::TYPE_HLS,
					'url'         => $embed->playlist,
					'preview'     => $embed->thumbnail,
					'description' => $embed->alt                 ?? '',
					'height'      => $embed->aspectRatio->height ?? null,
					'width'       => $embed->aspectRatio->width  ?? null,
				];
				Media::insert($media);
				break;

			case 'app.bsky.embed.external#view':
				$media = [
					'uri-id'      => $item['uri-id'],
					'type'        => PostMedia::TYPE_HTML,
					'url'         => $embed->external->uri,
					'preview'     => $embed->external->thumb ?? null,
					'name'        => $embed->external->title,
					'description' => $embed->external->description,
				];
				Media::insert($media);
				break;

			case 'app.bsky.embed.record#view':
				$original_uri = $uri = $this->getUri($embed->record);
				$type         = '$type';
				if (!empty($embed->record->record->$type)) {
					$embed_type = $embed->record->record->$type;
					if ($embed_type == 'app.bsky.graph.starterpack') {
						$this->addStarterpack($item, $embed->record);
						break;
					}
				}
				$fetched_uri = $this->getPostUri($uri, $item['uid']);
				if (!$fetched_uri) {
					$uri = $this->fetchMissingPost($uri, 0, Item::PR_FETCHED, $item['contact-id'], $level, $uri, false, $protocol);
				} else {
					$uri = $fetched_uri;
				}
				if ($uri) {
					$shared = Post::selectFirst(['uri-id'], ['uri' => $uri, 'uid' => [$item['uid'], 0]]);
					$uri_id = $shared['uri-id'] ?? 0;
				}
				if (!empty($uri_id)) {
					$item['quote-uri-id'] = $uri_id;
				} else {
					$this->logger->debug('Quoted post could not be fetched', ['original-uri' => $original_uri, 'uri' => $uri]);
				}
				break;

			case 'app.bsky.embed.recordWithMedia#view':
				$this->addMedia($embed->media, $item, $protocol, $level);
				$original_uri = $uri = $this->getUri($embed->record->record);
				$uri          = $this->fetchMissingPost($uri, 0, Item::PR_FETCHED, $item['contact-id'], $level, $uri, false, $protocol);
				if ($uri) {
					$shared = Post::selectFirst(['uri-id'], ['uri' => $uri, 'uid' => [$item['uid'], 0]]);
					$uri_id = $shared['uri-id'] ?? 0;
				}
				if (!empty($uri_id)) {
					$item['quote-uri-id'] = $uri_id;
				} else {
					$this->logger->debug('Quoted post could not be fetched', ['original-uri' => $original_uri, 'uri' => $uri]);
				}
				break;

			default:
				$this->logger->notice('Unhandled embed type', ['uri-id' => $item['uri-id'], 'type' => $embed->$type, 'embed' => $embed]);
				break;
		}
		return $item;
	}

	/**
	 * Add starter pack metadata as HTML media to the post.
	 *
	 * @param array $item
	 * @param stdClass $record
	 * @return void
	 */
	private function addStarterpack(array $item, stdClass $record)
	{
		$this->logger->debug('Received starterpack', ['uri-id' => $item['uri-id'], 'guid' => $item['guid'], 'uri' => $record->uri]);
		if (!preg_match('#^at://(.+)/app.bsky.graph.starterpack/(.+)#', (string) $record->uri, $matches)) {
			return;
		}

		$media = [
			'uri-id'      => $item['uri-id'],
			'type'        => PostMedia::TYPE_HTML,
			'url'         => 'https://bsky.app/starter-pack/' . $matches[1] . '/' . $matches[2],
			'name'        => $record->record->name,
			'description' => $record->record->description ?? '',
		];

		Media::insert($media);

		$fields = [
			'name'        => $record->record->name,
			'description' => $record->record->description ?? '',
		];
		Media::update($fields, ['uri-id' => $media['uri-id'], 'url' => $media['url']]);
	}

	/**
	 * Determine reply restrictions for a user based on threadgate rules.
	 *
	 * @param stdClass $post
	 * @param array $item
	 * @param int $post_reason
	 * @return int|null
	 */
	private function getRestrictionsForUser(stdClass $post, array $item, int $post_reason): ?int
	{
		if (!empty($post->viewer->replyDisabled)) {
			return Item::CANT_REPLY;
		}

		if (empty($post->threadgate)) {
			return null;
		}

		if (!isset($post->threadgate->record->allow)) {
			return null;
		}

		if ($item['uid'] == 0) {
			return Item::CANT_REPLY;
		}

		$restrict = true;
		$type     = '$type';

		foreach ($post->threadgate->record->allow as $allow) {
			switch ($allow->$type) {
				case 'app.bsky.feed.threadgate#followingRule':
					// Only followers can reply.
					if (Contact::isFollower($item['author-id'], $item['uid'])) {
						$restrict = false;
					}
					break;

				case 'app.bsky.feed.threadgate#mentionRule':
					// Only mentioned accounts can reply.
					if ($post_reason == Item::PR_TO) {
						$restrict = false;
					}
					break;

				case 'app.bsky.feed.threadgate#listRule':
					// Only accounts in the provided list can reply. We don't support this at the moment.
					break;
			}
		}

		return $restrict ? Item::CANT_REPLY : null;
	}

	/**
	 * Fetch, import and return the canonical URI of a missing post.
	 *
	 * @param string $uri
	 * @param int $uid
	 * @param int $post_reason
	 * @param int $causer
	 * @param int $level
	 * @param string $fallback
	 * @param bool $complete_thread
	 * @param int $Protocol
	 * @return string
	 */
	public function fetchMissingPost(string $uri, int $uid, int $post_reason, int $causer, int $level, string $fallback = '', bool $complete_thread = false, int $Protocol = Conversation::PARCEL_JETSTREAM): string
	{
		$timestamp = microtime(true);
		$stamp     = Strings::getRandomHex(30);
		$this->logger->debug('Fetch missing post', ['uri' => $uri, 'stamp' => $stamp]);

		$fetched_uri = $this->getPostUri($uri, $uid);
		if (!$complete_thread && !empty($fetched_uri)) {
			return $fetched_uri;
		}

		if (++$level > 100) {
			$this->logger->info('Recursion level too deep', ['level' => $level, 'uid' => $uid, 'uri' => $uri, 'fallback' => $fallback]);
			// When the level is too deep we will fallback to the parent uri.
			// Allthough the threading won't be correct, we at least had stored all posts and won't try again
			return $fallback;
		}

		$class = $this->getUriClass($uri);
		if (empty($class)) {
			return $fallback;
		}

		$fetch_uri = $class->uri;

		$this->logger->debug('Fetch missing post', ['level' => $level, 'uid' => $uid, 'uri' => $uri]);
		$data = $this->atprotocol->XRPCGet('app.bsky.feed.getPostThread', ['uri' => $fetch_uri], $this->atprotocol->getUserForProtocol($Protocol));
		if (empty($data) || empty($data->thread)) {
			$this->logger->info('Thread was not fetched', ['level' => $level, 'uid' => $uid, 'uri' => $uri, 'fallback' => $fallback]);
			if (microtime(true) - $timestamp > 2) {
				$this->logger->debug('Not fetched', ['duration' => round(microtime(true) - $timestamp, 3), 'uri' => $uri, 'stamp' => $stamp]);
			}
			return $fallback;
		}

		if (isset($data->thread->post->record->reply->root)) {
			$parent = $this->getUri($data->thread->post->record->reply->root);
			if (!$this->getPostUri($parent, $uid)) {
				$result = $this->fetchMissingPost($parent, $uid, $post_reason, $causer, $level, $parent, $complete_thread, $Protocol);
				$this->logger->debug('Root parent created', ['parent' => $result]);
			}
		}

		$this->logger->debug('Reply count', ['level' => $level, 'uid' => $uid, 'uri' => $uri]);

		if ($causer != 0) {
			$causer = Contact::getPublicContactId($causer, $uid);
		}

		if (!empty($data->thread->parent) && $complete_thread) {
			$parents = $this->fetchParents($data->thread->parent, $uid);

			foreach ($parents as $parent) {
				$uri_id = $this->processPost($parent, $uid, Item::PR_FETCHED, $causer, $level, $Protocol);
				$this->logger->debug('Parent created', ['uri-id' => $uri_id]);
			}
		}

		$uri = $this->processThread($data->thread, $uid, $post_reason, $causer, $level, $Protocol, $complete_thread);
		if (microtime(true) - $timestamp > 2) {
			$this->logger->debug('Fetched and processed post', ['duration' => round(microtime(true) - $timestamp, 3), 'uri' => $uri, 'stamp' => $stamp]);
		}
		return $uri;
	}

	/**
	 * Collect parent posts in top-down order that are not stored yet.
	 *
	 * @param stdClass $parent
	 * @param int $uid
	 * @param array $parents
	 * @return array
	 */
	private function fetchParents(stdClass $parent, int $uid, array $parents = []): array
	{
		if (!empty($parent->parent)) {
			$parents = $this->fetchParents($parent->parent, $uid, $parents);
		}

		if (!empty($parent->post) && empty($this->getPostUri($this->getUri($parent->post), $uid))) {
			$parents[] = $parent->post;
		}

		return $parents;
	}

	/**
	 * Process a thread node and optionally recurse into replies.
	 *
	 * @param stdClass $thread
	 * @param int $uid
	 * @param int $post_reason
	 * @param int $causer
	 * @param int $level
	 * @param int $protocol
	 * @param bool $complete_thread
	 * @return string
	 */
	private function processThread(stdClass $thread, int $uid, int $post_reason, int $causer, int $level, int $protocol, bool $complete_thread): string
	{
		if (empty($thread->post)) {
			$this->logger->info('Invalid post', ['post' => $thread]);
			return '';
		}
		$uri = $this->getUri($thread->post);

		$fetched_uri = $this->getPostUri($uri, $uid);
		if (empty($fetched_uri)) {
			$uri_id = $this->processPost($thread->post, $uid, $post_reason, $causer, $level, $protocol);
			if ($uri_id) {
				$this->logger->debug('Post has been processed and stored', ['uri-id' => $uri_id, 'uri' => $uri]);
				return $uri;
			} else {
				$this->logger->info('Post has not not been stored', ['uri' => $uri]);
				return '';
			}
		} else {
			$this->logger->debug('Post exists', ['uri' => $uri]);
			$uri = $fetched_uri;
		}

		if ($complete_thread) {
			foreach ($thread->replies ?? [] as $reply) {
				$reply_uri = $this->processThread($reply, $uid, Item::PR_FETCHED, $causer, $level, $protocol, $complete_thread);
				$this->logger->debug('Reply has been processed', ['uri' => $uri, 'reply' => $reply_uri]);
			}
		}

		return $uri;
	}

	/**
	 * Parse an AT URI into repository, collection and record key.
	 *
	 * @param string $uri
	 * @return stdClass|null
	 */
	public function getUriParts(string $uri): ?stdClass
	{
		$class = $this->getUriClass($uri);
		if (empty($class)) {
			return null;
		}

		return $this->atprotocol->getUriObject($class->uri);
	}

	/**
	 * Normalize a URI into its ATProto URI and CID components.
	 *
	 * @param string $uri
	 * @return stdClass|null
	 */
	public function getUriClass(string $uri): ?stdClass
	{
		if (empty($uri)) {
			return null;
		}

		$elements = explode(':', $uri);
		if ($elements[0] !== 'at') {
			$post = Post::selectFirstPost(['extid'], ['uri' => $uri]);
			return $this->getUriClass($post['extid'] ?? '');
		}

		$class = new stdClass();

		$class->cid = array_pop($elements);
		$class->uri = implode(':', $elements);

		if ((substr_count($class->uri, '/') == 2) && (substr_count((string) $class->cid, '/') == 2)) {
			$class->uri .= ':' . $class->cid;
			$class->cid = '';
		}

		return $class;
	}

	/**
	 * Look up the item URI identifier for a post URI or extid.
	 *
	 * @param string $uri
	 * @param int $uid
	 * @return int
	 */
	public function fetchUriId(string $uri, int $uid): int
	{
		$reply = Post::selectFirst(['uri-id'], ['uri' => $uri, 'uid' => [$uid, 0]]);
		if (!empty($reply['uri-id'])) {
			$this->logger->debug('Post exists', ['uri' => $uri]);
			return (int) $reply['uri-id'];
		}
		$reply = Post::selectFirst(['uri-id'], ['extid' => $uri, 'uid' => [$uid, 0]]);
		if (!empty($reply['uri-id'])) {
			$this->logger->debug('Post with extid exists', ['uri' => $uri]);
			return (int) $reply['uri-id'];
		}
		return 0;
	}

	/**
	 * Find user IDs that already contain a specific post URI.
	 *
	 * @param string $uri
	 * @param bool $with_public_user
	 * @return array
	 */
	private function getPostUids(string $uri, bool $with_public_user): array
	{
		$condition = $with_public_user ? [] : ["`uid` != ?", 0];

		$uids  = [];
		$posts = Post::select(['uid'], DBA::mergeConditions(['uri' => $uri], $condition));
		while ($post = Post::fetch($posts)) {
			$uids[] = $post['uid'];
		}
		$this->db->close($posts);

		$posts = Post::select(['uid'], DBA::mergeConditions(['extid' => $uri], $condition));
		while ($post = Post::fetch($posts)) {
			$uids[] = $post['uid'];
		}
		$this->db->close($posts);
		return array_unique($uids);
	}

	/**
	 * Check whether a post already exists by URI or extid for one of the given users.
	 *
	 * @param string $uri
	 * @param array $uids
	 * @return bool
	 */
	private function postExists(string $uri, array $uids): bool
	{
		if (Post::exists(['uri' => $uri, 'uid' => $uids])) {
			return true;
		}

		return Post::exists(['extid' => $uri, 'uid' => $uids]);
	}

	/**
	 * Build the canonical URI with CID from a post object.
	 *
	 * @param stdClass $post
	 * @return string
	 */
	public function getUri(stdClass $post): string
	{
		if (empty($post->cid)) {
			$this->logger->info('Invalid URI', ['post' => $post]);
			return '';
		}
		return $post->uri . ':' . $post->cid;
	}

	/**
	 * Resolve a post URI to a stored canonical URI for a user.
	 *
	 * @param string $uri
	 * @param int $uid
	 * @return string
	 */
	public function getPostUri(string $uri, int $uid): string
	{
		if (Post::exists(['uri' => $uri, 'uid' => [$uid, 0]])) {
			$this->logger->debug('Post exists', ['uri' => $uri]);
			return $uri;
		}

		$reply = Post::selectFirst(['uri'], ['extid' => $uri, 'uid' => [$uid, 0]]);
		if (!empty($reply['uri'])) {
			$this->logger->debug('Post with extid exists', ['uri' => $uri]);
			return $reply['uri'];
		}
		return '';
	}
}
