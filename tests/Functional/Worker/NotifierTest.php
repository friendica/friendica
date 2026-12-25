<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Worker;

use Friendica\Core\Protocol;
use Friendica\Database\DBA;
use Friendica\DI;
use Friendica\Model\Contact;
use Friendica\Model\ItemURI;
use Friendica\Protocol\Delivery;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\Strings;
use Friendica\Worker\Notifier;

final class NotifierTest extends FixtureTestCase
{
	private const UID = 1042;

	private function createContact(string $name, int $relation, string $host = ''): void
	{
		$host   = $host ?: 'https://' . $name . '.example';
		$url    = $host . '/profile/' . $name;
		$uri_id = ItemURI::insert(['uri' => $url]);
		$fields = ['uri-id' => $uri_id, 'url' => $url, 'nurl' => Strings::normaliseLink($url), 'nick' => $name, 'name' => $name, 'network' => Protocol::ACTIVITYPUB, 'pending' => false, 'blocked' => false, 'created' => DateTimeFormat::utcNow()];

		DBA::insert('contact', $fields + ['uid' => 0]);
		DBA::insert('contact', $fields + ['uid' => self::UID, 'rel' => $relation]);
		DBA::insert('apcontact', ['url' => $url, 'uri-id' => $uri_id, 'type' => 'Person', 'inbox' => $host . '/inbox', 'updated' => DateTimeFormat::utcNow(), 'pubkey' => 'key']);
	}

	public function testAccountRemovalIsQueuedForRemoteFollowers(): void
	{
		$this->createContact('follower', Contact::FOLLOWER);
		$this->createContact('friend', Contact::FRIEND);
		$this->createContact('sharing', Contact::SHARING);
		$this->createContact('local', Contact::FOLLOWER, (string) DI::baseUrl());

		DI::appHelper()->setQueue(['created' => DateTimeFormat::utcNow(), 'priority' => 20]);
		Notifier::execute(Delivery::REMOVAL, self::UID);

		$queued = array_map(
			static fn (array $job): array => array_slice(json_decode($job['parameter'], true), 0, 4),
			DI::dba()->selectToArray('workerqueue', ['parameter'], ['command' => 'APDelivery']),
		);

		self::assertEqualsCanonicalizing([
			[Delivery::REMOVAL, 0, 'https://follower.example/inbox', self::UID],
			[Delivery::REMOVAL, 0, 'https://friend.example/inbox', self::UID],
		], $queued);
	}
}
