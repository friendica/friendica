<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Worker;

use Friendica\DI;
use Friendica\Model\Verb;
use Friendica\Protocol\Activity;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Worker\PushSubscription;

final class PushSubscriptionTest extends FixtureTestCase
{
	private const UID = 1042;

	/**
	 * The keys of the subscription are invalid, so that nothing can be sent
	 */
	private function pushNotification(bool $push): void
	{
		$dba = DI::dba();
		$dba->insert('application', ['client_id' => 'client', 'client_secret' => 'secret', 'name' => 'Application', 'redirect_uri' => 'urn:ietf:wg:oauth:2.0:oob']);
		$application = $dba->lastInsertId();
		$dba->insert('application-token', ['application-id' => $application, 'uid' => self::UID, 'code' => 'code', 'access_token' => 'token', 'created_at' => DateTimeFormat::utcNow(), 'scopes' => $push ? 'read push' : 'read', 'read' => true, 'push' => $push]);
		$dba->insert('subscription', ['application-id' => $application, 'uid' => self::UID, 'endpoint' => 'https://push.invalid', 'pubkey' => 'invalid', 'secret' => 'invalid']);
		$subscription = $dba->lastInsertId();
		$dba->insert('notification', ['uid' => self::UID, 'vid' => Verb::getID(Activity::LIKE), 'type' => 1, 'actor-id' => 3044, 'target-uri-id' => 20001, 'parent-uri-id' => 20001, 'created' => DateTimeFormat::utcNow()]);

		PushSubscription::execute($subscription, $dba->lastInsertId());
	}

	public function testNotificationIsEncryptedWithPushScope(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('uncompressed keys');

		$this->pushNotification(true);
	}

	public function testNotificationIsSkippedWithoutPushScope(): void
	{
		$this->expectNotToPerformAssertions();

		$this->pushNotification(false);
	}
}
