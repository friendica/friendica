<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Model\Post;

use Friendica\Database\DBA;
use Friendica\Core\Protocol;
use Friendica\Core\Worker;
use Friendica\Database\Database;
use Friendica\DI;
use Friendica\Model\Item;
use Friendica\Model\Post;
use Friendica\Model\Tag;
use Friendica\Util\DateTimeFormat;

class Delayed
{
	/**
	 * The content of the post is posted as is. Connector settings are using the default settings.
	 * This is used for automated scheduled posts via feeds or from the API.
	 */
	public const PREPARED = 0;
	/**
	 * Like PREPARED, but additionally the connector settings can differ.
	 * This is used when manually publishing scheduled posts.
	 */
	public const PREPARED_NO_HOOK = 2;

	/**
	 * Insert a new delayed post
	 *
	 * @param string $uri
	 * @param array  $item
	 * @param int    $notify
	 * @param int    $preparation_mode
	 * @param string $delayed
	 * @param array  $taglist
	 * @param array  $attachments
	 * @return int   ID of the created delayed post entry
	 */
	public static function add(string $uri, array $item, int $notify = 0, int $preparation_mode = self::PREPARED, string $delayed = '', array $taglist = [], array $attachments = [])
	{
		if (empty($item['uid']) || self::exists($uri, $item['uid'])) {
			DI::logger()->notice('No uid or already found');
			return 0;
		}

		$delayed_timestamp = 0;

		if (empty($delayed)) {
			$system_min_posting = DI::config()->get('system', 'minimum_posting_interval');
			$user_min_posting   = DI::pConfig()->get($item['uid'], 'system', 'minimum_posting_interval', 0, true);
			$min_posting        = max($system_min_posting, $user_min_posting) * 60;
			$last_publish       = DI::pConfig()->get($item['uid'], 'system', 'last_publish', 0, true);
			$next_publish       = max($last_publish + $min_posting, time());
			$delayed_timestamp  = $next_publish;
			$delayed            = date(DateTimeFormat::MYSQL, $delayed_timestamp);
		}

		DI::logger()->notice('Adding post for delayed publishing', ['uid' => $item['uid'], 'delayed' => $delayed, 'uri' => $uri]);

		$wid = Worker::add(['priority' => Worker::PRIORITY_HIGH, 'delayed' => $delayed], 'DelayedPublish', $item, $notify, $taglist, $attachments, $preparation_mode, $uri);
		if (!$wid) {
			return 0;
		}

		$delayed_post = [
			'uri'     => $uri,
			'uid'     => $item['uid'],
			'delayed' => $delayed,
			'wid'     => $wid,
		];

		if (DBA::insert('delayed-post', $delayed_post, Database::INSERT_IGNORE)) {
			return DBA::lastInsertId();
		} else {
			return 0;
		}
	}

	/**
	 * Delete a delayed post
	 *
	 * @param string $uri
	 * @param int    $uid
	 *
	 * @return bool delete success
	 */
	private static function delete(string $uri, int $uid)
	{
		return DBA::delete('delayed-post', ['uri' => $uri, 'uid' => $uid]);
	}

	/**
	 * Delete scheduled posts and the associated workerqueue entry
	 *
	 * @param integer $id
	 * @return void
	 */
	public static function deleteById(int $id)
	{
		$post = DBA::selectFirst('delayed-post', ['wid'], ['id' => $id]);
		if (empty($post['wid'])) {
			return;
		}

		DBA::delete('delayed-post', ['id' => $id]);
		DBA::delete('workerqueue', ['id' => $post['wid']]);
	}

	/**
	 * Check if an entry exists
	 *
	 * @param string $uri
	 * @param int    $uid
	 *
	 * @return bool "true" if an entry with that URI exists
	 */
	public static function exists(string $uri, int $uid)
	{
		return DBA::exists('delayed-post', ['uri' => $uri, 'uid' => $uid]);
	}

	/**
	 * Fetch parameters for delayed posts
	 *
	 * @param integer $id
	 * @return array
	 */
	public static function getParametersForid(int $id)
	{
		$delayed = DBA::selectFirst('delayed-post', ['id', 'uid', 'wid', 'delayed'], ['id' => $id]);
		if (empty($delayed['wid'])) {
			return [];
		}

		$worker = DBA::selectFirst('workerqueue', ['parameter'], ['id' => $delayed['wid'], 'command' => 'DelayedPublish']);
		if (empty($worker)) {
			return [];
		}

		$parameters = json_decode((string) $worker['parameter'], true);
		if (empty($parameters)) {
			return [];
		}

		// Make sure to only publish the attachments in the dedicated array field
		if (empty($parameters[3]) && !empty($parameters[0]['attachments'])) {
			$parameters[3] = $parameters[0]['attachments'];
			unset($parameters[0]['attachments']);
		}

		return [
			'parameters'  => $delayed,
			'item'        => $parameters[0],
			'notify'      => $parameters[1],
			'taglist'     => $parameters[2],
			'attachments' => $parameters[3],
			'unprepared'  => $parameters[4],
			'uri'         => $parameters[5],
		];
	}

	/**
	 * Fetch the parameters of a scheduled post that the user can edit in the composer.
	 * Only top-level posts from the web composer qualify, API and feed posts carry data the composer can't show.
	 * Group editor posts are excluded too, the composer can't send them as group posts.
	 *
	 * @return array parameters as returned by getParametersForid(), empty if not editable
	 */
	public static function getEditableForUser(int $id, int $uid): array
	{
		$parameters = self::getParametersForid($id);
		if (empty($parameters) || (int) $parameters['parameters']['uid'] !== $uid) {
			return [];
		}

		if (!self::isEditable($parameters)) {
			return [];
		}

		return $parameters;
	}

	/**
	 * Whether the parameters returned by getParametersForid() belong to a post the composer can edit.
	 */
	public static function isEditable(array $parameters): bool
	{
		return (int) $parameters['unprepared'] === self::PREPARED_NO_HOOK
			&& isset($parameters['item']['gravity'])
			&& (int) $parameters['item']['gravity'] === Item::GRAVITY_PARENT
			&& empty($parameters['item']['audience'])
			&& empty($parameters['attachments'])
			&& empty($parameters['taglist']);
	}

	/**
	 * Publish a delayed post
	 *
	 * @param array  $item
	 * @param int    $notify
	 * @param array  $taglist
	 * @param array  $attachments
	 * @param int    $preparation_mode
	 * @param string $uri
	 */
	public static function publish(array $item, int $notify = 0, array $taglist = [], array $attachments = [], int $preparation_mode = self::PREPARED, string $uri = ''): int
	{
		if (empty($uri) && !empty($item['uri'])) {
			$uri = $item['uri'];
		}

		if (self::isFeedDuplicate($item)) {
			if (!empty($uri) && self::exists($uri, $item['uid'])) {
				self::delete($uri, $item['uid']);
			}
			return 0;
		}

		if (!empty($attachments)) {
			$item['attachments'] = $attachments;
		}

		$id = Item::insert($item, $notify, $preparation_mode == self::PREPARED);

		DI::logger()->notice('Post stored', ['id' => $id, 'uid' => $item['uid'], 'cid' => $item['contact-id'] ?? 'N/A']);

		if (!empty($uri) && self::exists($uri, $item['uid'])) {
			self::delete($uri, $item['uid']);
		}

		if (!empty($id) && (!empty($taglist) || !empty($attachments))) {
			$feeditem = Post::selectFirst(['uri-id', 'uid', 'origin', 'wall'], ['id' => $id]);

			foreach ($taglist as $tag) {
				Tag::store($feeditem['uri-id'], Tag::HASHTAG, $tag);
			}

			if ($feeditem['origin'] && $feeditem['wall']) {
				DI::cache()->delete(Tag::TAG_CLOUD_CACHE_KEY . $feeditem['uid']);
			}
		}

		return $id;
	}

	/**
	 * Some feeds change the guid of an entry (e.g. the BBC adds a changing counter), so the entry is checked by its content.
	 * The link alone isn't enough, since different entries can end up with the same link (e.g. via "og:url").
	 * So the title is checked as well, or the body when the entry has got no title.
	 *
	 * @param array $item
	 * @return boolean
	 */
	private static function isFeedDuplicate(array $item): bool
	{
		if ((($item['network'] ?? '') !== Protocol::FEED) || empty($item['plink'])) {
			return false;
		}

		$condition = ['uid' => $item['uid'], 'contact-id' => $item['contact-id'], 'plink' => $item['plink']];
		if (!empty($item['title'])) {
			$condition['title'] = $item['title'];
		} elseif (!empty($item['body'])) {
			$condition['body'] = $item['body'];
		} else {
			return false;
		}

		if (!Post::exists($condition)) {
			return false;
		}

		DI::logger()->info('Feed post with the same link and content already exists', ['uid' => $item['uid'], 'uri' => $item['uri'], 'plink' => $item['plink'], 'title' => $item['title'] ?? '']);
		return true;
	}
}
