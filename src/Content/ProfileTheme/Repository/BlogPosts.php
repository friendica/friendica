<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Content\ProfileTheme\Repository;

use Friendica\Core\Protocol;
use Friendica\Database\Database;
use Friendica\Database\DBA;
use Friendica\Model\Item;
use Friendica\Model\Tag;
use Friendica\Protocol\Activity;

/**
 * Read repository for the posts and reshares of a user as everybody can see them.
 *
 * The permissions of the current visitor are ignored by intention, so the result is the same for all visitors.
 */
final readonly class BlogPosts
{
	private const FIELDS = [
		'uri-id', 'uri', 'guid', 'uid', 'verb', 'thr-parent-id', 'parent-uri-id', 'quote-uri-id', 'quote-uri', 'created', 'received', 'network', 'plink',
		'title', 'body', 'content-warning', 'sensitive', 'has-media', 'author-id', 'author-name', 'author-nick', 'author-link', 'author-avatar', 'owner-id',
		'question-id', 'question-multiple', 'question-voters', 'question-end-time',
	];

	/** Highest number of comments and of other activities */
	private const MAX_NOTES = 100;

	private const PUBLIC_CONDITION = '`uid` = ? AND `visible` AND NOT `deleted` AND `private` != ? AND NOT `author-blocked` AND NOT `owner-blocked`';

	public function __construct(private Database $db) {}

	/**
	 * @param array $filter Result of createTagFilter() or createPeriodFilter(), empty for all posts
	 *
	 * @return array[] Posts and reshares, newest first
	 */
	public function select(int $uid, int $start, int $limit, array $filter = []): array
	{
		$condition = DBA::mergeConditions($this->getCondition($uid), $filter);

		return $this->db->selectToArray('post-origin-view', self::FIELDS, $condition, ['order' => ['received' => true, 'uri-id' => true], 'limit' => [$start, $limit]]);
	}

	/**
	 * @param array $filter Same as for select()
	 */
	public function count(int $uid, array $filter = []): int
	{
		return $this->db->count('post-origin-view', DBA::mergeConditions($this->getCondition($uid), $filter));
	}

	public function createTagFilter(int $uid, string $tag): array
	{
		// Reshares have no tags, the ones of the reshared post are displayed
		return [
			'((`verb` = ? AND `thr-parent-id` IN (SELECT `uri-id` FROM `tag-view` WHERE `name` = ? AND `type` = ?))
			OR `uri-id` IN (SELECT `uri-id` FROM `tag-search-view` WHERE `name` = ? AND `uid` = ?))',
			Activity::ANNOUNCE, $tag, Tag::HASHTAG, $tag, $uid,
		];
	}

	/**
	 * @param string $first UTC time of the first second
	 * @param string $last  UTC time of the last second
	 */
	public function createPeriodFilter(string $first, string $last): array
	{
		return ['`received` BETWEEN ? AND ?', $first, $last];
	}

	public function selectByGuid(int $uid, string $guid): ?array
	{
		return $this->db->selectFirst('post-origin-view', self::FIELDS, DBA::mergeConditions($this->getCondition($uid), ['guid' => $guid])) ?: null;
	}

	/**
	 * @param int $uriId Post to start from, needed when several posts have the same time
	 *
	 * @return ?array GUID and time of the next newer post
	 */
	public function selectNewer(int $uid, string $received, int $uriId = PHP_INT_MAX): ?array
	{
		$condition = DBA::mergeConditions($this->getCondition($uid), ['(`received` > ? OR (`received` = ? AND `uri-id` > ?))', $received, $received, $uriId]);

		return $this->db->selectFirst('post-origin-view', ['guid', 'received'], $condition, ['order' => ['received', 'uri-id']]) ?: null;
	}

	/**
	 * @param int $uriId Post to start from, needed when several posts have the same time
	 *
	 * @return ?array GUID and time of the next older post
	 */
	public function selectOlder(int $uid, string $received, int $uriId = 0): ?array
	{
		$condition = DBA::mergeConditions($this->getCondition($uid), ['(`received` < ? OR (`received` = ? AND `uri-id` < ?))', $received, $received, $uriId]);

		return $this->db->selectFirst('post-origin-view', ['guid', 'received'], $condition, ['order' => ['received' => true, 'uri-id' => true]]) ?: null;
	}

	/**
	 * Select posts of any author, for example reshared or quoted ones
	 *
	 * @param int[] $uriIds
	 *
	 * @return array<int, array> Posts with the uri-id as key, posts that aren't public are missing
	 */
	public function selectPublic(array $uriIds): array
	{
		if (empty($uriIds)) {
			return [];
		}

		return array_column($this->db->selectToArray('post-user-view', self::FIELDS, $this->getPublicCondition(['uri-id' => $uriIds])), null, 'uri-id');
	}

	/**
	 * Select the comments of the thread and the likes, reactions and reshares of the post, without the ones that aren't public
	 *
	 * @param int $uid Contacts that are blocked or ignored by this user are left out
	 *
	 * @return array{notes: list<array>, isComplete: bool} Notes with the oldest first, not complete when there are more than the limit
	 */
	public function selectNotes(int $uid, int $uriId): array
	{
		$author = ['NOT `author-id` IN (SELECT `cid` FROM `user-contact` WHERE `uid` = ? AND (`blocked` OR `ignored`))', $uid];

		// One more than displayed is fetched to know if there are more
		$comments = $this->db->selectToArray(
			'post-user-view',
			self::FIELDS,
			DBA::mergeConditions($this->getPublicCondition(['parent-uri-id' => $uriId, 'gravity' => Item::GRAVITY_COMMENT]), $author),
			['order' => ['created'], 'limit' => self::MAX_NOTES + 1],
		);

		$activities = $this->db->selectToArray(
			'post-user-view',
			self::FIELDS,
			DBA::mergeConditions($this->getPublicCondition([
				'thr-parent-id' => $uriId,
				'gravity'       => Item::GRAVITY_ACTIVITY,
				'verb'          => [Activity::LIKE, Activity::EMOJIREACT, Activity::ANNOUNCE],
			]), $author),
			['order' => ['received' => true], 'limit' => self::MAX_NOTES + 1],
		);

		$isComplete = count($comments) <= self::MAX_NOTES && count($activities) <= self::MAX_NOTES;
		$notes      = array_slice($comments, 0, self::MAX_NOTES);

		// The same activity can exist more than once
		foreach (array_slice($activities, 0, self::MAX_NOTES) as $activity) {
			$notes[$activity['verb'] . $activity['body'] . $activity['author-id']] = $activity;
		}

		usort($notes, fn (array $a, array $b): int => $a['created'] <=> $b['created']);

		return ['notes' => $notes, 'isComplete' => $isComplete];
	}

	/**
	 * @param int[] $contactIds Public contacts
	 *
	 * @return bool Whether one of the contacts doesn't want to be found by search engines
	 */
	public function hasUnsearchableAuthor(array $contactIds): bool
	{
		return $this->db->exists('contact', ['unsearchable' => true, 'id' => $contactIds]);
	}

	/**
	 * @param int[] $uriIds
	 *
	 * @return array<int, string[]> Names of the hashtags with the uri-id as key
	 */
	public function selectHashtags(array $uriIds): array
	{
		if (empty($uriIds)) {
			return [];
		}

		$tags = [];
		foreach ($this->db->selectToArray('tag-view', ['uri-id', 'name'], ['uri-id' => $uriIds, 'type' => Tag::HASHTAG]) as $tag) {
			$tags[$tag['uri-id']][] = $tag['name'];
		}

		return $tags;
	}

	/**
	 * @param int[] $uriIds
	 *
	 * @return array<int, int> Number of likes, reactions, reshares and comments with the uri-id as key
	 */
	public function countReactions(array $uriIds): array
	{
		if (empty($uriIds)) {
			return [];
		}

		$condition = ['uri-id' => $uriIds, 'verb' => [Activity::LIKE, Activity::EMOJIREACT, Activity::ANNOUNCE, Activity::POST]];

		$counts = [];
		foreach ($this->db->selectToArray('post-counts-view', ['uri-id', 'count'], $condition) as $count) {
			$counts[$count['uri-id']] = ($counts[$count['uri-id']] ?? 0) + $count['count'];
		}

		return $counts;
	}

	/**
	 * The reshared posts are limited to the same networks as on the regular profile
	 */
	private function getCondition(int $uid): array
	{
		return [
			'`uid` = ? AND `self` AND `origin` AND `visible` AND NOT `deleted` AND `private` != ? AND `network` IN (?, ?, ?)
			AND ((`gravity` = ? AND `wall`) OR (`gravity` = ? AND `verb` = ?
				AND EXISTS(SELECT `uri-id` FROM `post-user-view` WHERE `uri-id` = `post-origin-view`.`thr-parent-id` AND `gravity` = ? AND `network` IN (?, ?) AND ' . self::PUBLIC_CONDITION . ')))',
			$uid, Item::PRIVATE, ...Protocol::FEDERATED,
			...[Item::GRAVITY_PARENT, Item::GRAVITY_ACTIVITY, Activity::ANNOUNCE, Item::GRAVITY_PARENT, Protocol::ACTIVITYPUB, Protocol::DFRN, 0, Item::PRIVATE],
		];
	}

	private function getPublicCondition(array $condition): array
	{
		return DBA::mergeConditions($condition, [self::PUBLIC_CONDITION, 0, Item::PRIVATE]);
	}
}
