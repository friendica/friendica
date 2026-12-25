<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Domain\Contact\Avatar;
use Friendica\Domain\Contact\Protocol;
use Friendica\Base\Queue\Worker;
use Friendica\Base\Database\DBA;
use Friendica\Base\Database\DBStructure;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Media\Photo;
use Friendica\Base\Util\DateTimeFormat;

/**
 * Removes public contacts that aren't in use
 */
class RemoveUnusedContacts
{
	public static function execute()
	{
		$last = DBA::selectFirst('contact', ['id'], [], ['order' => ['id' => true]]);
		$max  = $last['id'] ?? 0;

		$count = 0;
		$start = 0;
		while ($start < $max) {
			$removed = self::removeContacts($start, $start + 100000);
			$count += $removed;

			// Outside of the maintenance window only a limited number of contacts is removed
			if (($count >= 1000) && !Worker::isInMaintenanceWindow()) {
				DI::logger()->info('Removal stopped outside of the maintenance window', ['count' => $count, 'start' => $start]);
				break;
			}

			// When the limit had been reached, the range is checked again
			if ($removed < 1000) {
				$start += 100000;
			}
		}

		self::removeEntriesWithoutContact('apcontact');
		self::removeEntriesWithoutContact('diaspora-contact');
	}

	/**
	 * Remove entries of the given table that haven't been updated for 30 days and have no related contact
	 *
	 * @param string $table "apcontact" or "diaspora-contact"
	 */
	private static function removeEntriesWithoutContact(string $table)
	{
		DI::logger()->notice('Remove entries with no related contact', ['table' => $table]);

		$condition = ["`uri-id` NOT IN (SELECT `uri-id` FROM `contact` WHERE `uri-id` IS NOT NULL)"];
		$updated   = DateTimeFormat::utc('now - 30 days');

		// Collecting the candidates without checking "updated" only needs the "uri-id" index and avoids reading the whole table
		$uris  = DBA::select($table, ['uri-id'], $condition);
		$count = 0;
		while ($rows = DBA::toArray($uris, false, 100)) {
			DBA::delete($table, DBA::mergeConditions(['uri-id' => array_column($rows, 'uri-id')], $condition, ["`updated` < ?", $updated]));
			$count += DBA::affectedRows();
		}
		DBA::close($uris);

		DI::logger()->notice('Removed entries with no related contact', ['table' => $table, 'count' => $count]);
	}

	/**
	 * Remove unused public contacts in the given id range
	 *
	 * @return int number of removed contacts
	 */
	public static function removeContacts(int $start, int $end): int
	{
		DI::logger()->notice('Starting removal', ['start' => $start, 'end' => $end]);

		$condition = [
			"`id` != ? AND `id` > ? AND `id` <= ? AND `uid` = ? AND NOT `self` AND NOT `uri-id` IN (SELECT `uri-id` FROM `contact` WHERE `uid` != ? AND `uri-id` IS NOT NULL)
			AND NOT EXISTS(SELECT `author-id` FROM `post-user` WHERE `author-id` = `contact`.`id`)
			AND NOT EXISTS(SELECT `owner-id` FROM `post-user` WHERE `owner-id` = `contact`.`id`)
			AND NOT EXISTS(SELECT `causer-id` FROM `post-user` WHERE `causer-id` IS NOT NULL AND `causer-id` = `contact`.`id`)
			AND NOT EXISTS(SELECT `cid` FROM `post-tag` WHERE `cid` = `contact`.`id`)
			AND NOT EXISTS(SELECT `author-id` FROM `listen` WHERE `author-id` = `contact`.`id`)
			AND NOT EXISTS(SELECT `contact-id` FROM `post-user` WHERE `contact-id` = `contact`.`id`)
			AND NOT EXISTS(SELECT `cid` FROM `user-contact` WHERE `cid` = `contact`.`id`)
			AND NOT EXISTS(SELECT `cid` FROM `event` WHERE `cid` = `contact`.`id`)
			AND NOT EXISTS(SELECT `cid` FROM `group` WHERE `cid` = `contact`.`id`)
			AND NOT EXISTS(SELECT `author-id` FROM `mail` WHERE `author-id` = `contact`.`id`)
			AND NOT EXISTS(SELECT `contact-id` FROM `mail` WHERE `contact-id` = `contact`.`id`)
			AND NOT EXISTS(SELECT `contact-id` FROM `group_member` WHERE `contact-id` = `contact`.`id`)
			AND `created` < ?", 0, $start, $end, 0, 0, DateTimeFormat::utc('now - 7 days'),
		];

		if (!DI::config()->get('system', 'remove_all_unused_contacts')) {
			$condition2 = [
				"(NOT `network` IN (?, ?, ?, ?, ?, ?) OR `archive`)",
				Protocol::DFRN, Protocol::DIASPORA, Protocol::OSTATUS, Protocol::FEED, Protocol::MAIL, Protocol::ACTIVITYPUB,
			];

			$condition = DBA::mergeConditions($condition2, $condition);
		}

		$contacts = DBA::select('contact', ['id', 'uid', 'photo', 'thumb', 'micro'], $condition, ['limit' => 1000]);
		$count    = 0;
		while ($contact = DBA::fetch($contacts)) {
			++$count;
			Photo::delete(['uid' => $contact['uid'], 'contact-id' => $contact['id']]);
			Avatar::deleteCache($contact);

			if (DBStructure::existsTable('thread')) {
				DBA::delete('thread', ['owner-id' => $contact['id']]);
				DBA::delete('thread', ['author-id' => $contact['id']]);
			}
			if (DBStructure::existsTable('item')) {
				DBA::delete('item', ['owner-id' => $contact['id']]);
				DBA::delete('item', ['author-id' => $contact['id']]);
				DBA::delete('item', ['causer-id' => $contact['id']]);
			}

			// There should be none entry for the contact in these tables when none was found in "post-user".
			// But we want to be sure since the foreign key prohibits deletion otherwise.
			DBA::delete('post', ['owner-id' => $contact['id']]);
			DBA::delete('post', ['author-id' => $contact['id']]);
			DBA::delete('post', ['causer-id' => $contact['id']]);

			DBA::delete('post-thread', ['owner-id' => $contact['id']]);
			DBA::delete('post-thread', ['author-id' => $contact['id']]);
			DBA::delete('post-thread', ['causer-id' => $contact['id']]);

			DBA::delete('post-thread-user', ['owner-id' => $contact['id']]);
			DBA::delete('post-thread-user', ['author-id' => $contact['id']]);
			DBA::delete('post-thread-user', ['causer-id' => $contact['id']]);

			Contact::deleteById($contact['id']);
		}
		DBA::close($contacts);
		DI::logger()->notice('Removal done', ['start' => $start, 'end' => $end, 'count' => $count]);
		return $count;
	}
}
