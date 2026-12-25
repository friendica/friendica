<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Delivery\Worker;

use Friendica\Base\Queue\Worker;
use Friendica\Base\Database\DBA;
use Friendica\DI;
use Friendica\Domain\Contact\Contact;
use Friendica\Domain\Server\GServer;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Strings;

class UpdateGServers
{
	/**
	 * Updates a defined number of servers
	 */
	public static function execute()
	{
		$update_limit = DI::config()->get('system', 'gserver_update_limit');
		if (empty($update_limit)) {
			return;
		}

		$updating = Worker::countWorkersByCommand('UpdateGServer');
		$limit    = $update_limit - $updating;
		if ($limit <= 0) {
			DI::logger()->info('The number of currently running jobs exceed the limit');
			return;
		}

		$total     = DBA::count('gserver');
		$condition = ["NOT `blocked` AND `next_contact` < ? AND (`nurl` != ? OR `url` != ?)",  DateTimeFormat::utcNow(), '', ''];
		$outdated  = DBA::count('gserver', $condition);
		DI::logger()->info('Server status', ['total' => $total, 'outdated' => $outdated, 'updating' => $limit]);

		$gservers = DBA::select('gserver', ['id', 'url', 'nurl', 'failed', 'created', 'last_contact'], $condition, ['limit' => $limit]);
		if (!DBA::isResult($gservers)) {
			return;
		}

		$abandoned_days = (int) DI::config()->get('system', 'gserver_abandoned_days');
		$now            = DateTimeFormat::utcNow();

		$count = 0;
		while ($gserver = DBA::fetch($gservers)) {
			if ($gserver['failed'] && GServer::isAbandoned($gserver['created'], $gserver['last_contact'], $abandoned_days, $now) && !Contact::exists(['gsid' => $gserver['id'], 'local-data' => true])) {
				$next_update = GServer::getNextUpdateDate(false, $gserver['created'], $gserver['last_contact']);
				DI::logger()->debug('Skip abandoned server without contacts with local data', ['url' => $gserver['url'], 'next_update' => $next_update]);
				GServer::update(['next_contact' => $next_update], ['nurl' => $gserver['nurl']]);
				continue;
			}

			if (DI::config()->get('system', 'update_active_contacts') && !Contact::exists(['gsid' => $gserver['id'], 'local-data' => true])) {
				$next_update = GServer::getNextUpdateDate(!$gserver['failed'], $gserver['created'], $gserver['last_contact']);
				DI::logger()->debug('Skip server without contacts with local data', ['url' => $gserver['url'], 'failed' => $gserver['failed'], 'next_update' => $next_update]);
				GServer::update(['next_contact' => $next_update], ['nurl' => $gserver['nurl']]);
				continue;
			}

			// Sometimes the "nurl" and "url" doesn't seem to fit, see https://forum.friendi.ca/display/ec054ce7-155f-c94d-6159-f50372664245
			// There are duplicated "url" but not "nurl". So we check both addresses instead of just overwriting them,
			// since that would mean loosing data.
			if (!empty($gserver['url'])) {
				if (UpdateGServer::add(Worker::PRIORITY_LOW, $gserver['url'])) {
					$count++;
				}
			}
			if (!empty($gserver['nurl']) && ($gserver['nurl'] != Strings::normaliseLink($gserver['url']))) {
				if (UpdateGServer::add(Worker::PRIORITY_LOW, $gserver['nurl'])) {
					$count++;
				}
			}
			Worker::coolDown();
		}
		DBA::close($gservers);
		DI::logger()->info('Updated servers', ['count' => $count]);
	}
}
