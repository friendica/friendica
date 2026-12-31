<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Worker;

use Friendica\Core\Protocol;
use Friendica\Core\Worker;
use Friendica\DI;
use Friendica\Protocol\Delivery;
use Friendica\Test\FixtureTestCase;
use Friendica\Worker\Notifier;

final class NotifierTest extends FixtureTestCase
{
	private const POST_URI_ID = 20001; // Local post of the user from api.fixture.php.

	private const USER_ID = 1042;

	private int $mailContactId;

	protected function setUp(): void
	{
		parent::setUp();

		$dba = DI::dba();
		$dba->insert('contact', [
			'uid' => self::USER_ID, 'network' => Protocol::MAIL, 'name' => 'Mail', 'addr' => 'mail@example.com',
			'url' => 'mailto:mail@example.com', 'nurl' => 'mailto:mail@example.com', 'blocked' => false, 'pending' => false,
		]);
		$this->mailContactId = (int) $dba->lastInsertId();
		$dba->insert('permissionset', ['uid' => self::USER_ID, 'allow_cid' => '<' . $this->mailContactId . '>', 'allow_gid' => '', 'deny_cid' => '', 'deny_gid' => '']);
		$dba->update('post-user', ['psid' => (int) $dba->lastInsertId()], ['uri-id' => self::POST_URI_ID, 'uid' => self::USER_ID]);
		$dba->delete('workerqueue', ['done' => false]);

		DI::appHelper()->setQueue(['priority' => Worker::PRIORITY_HIGH, 'created' => '2026-01-01 00:00:00']);
	}

	private function mailJobs(): int
	{
		return DI::dba()->count('workerqueue', [
			'command'   => 'Delivery',
			'parameter' => json_encode([Delivery::POST, self::POST_URI_ID, $this->mailContactId, self::USER_ID]),
		]);
	}

	public function testNewPostIsMailed(): void
	{
		Notifier::execute(Delivery::POST, self::POST_URI_ID, self::USER_ID);

		self::assertSame(1, $this->mailJobs());
	}

	public function testRefreshedPostIsNotMailedAgain(): void
	{
		Notifier::execute(Delivery::POST, self::POST_URI_ID, self::USER_ID, false);

		self::assertSame(0, $this->mailJobs());
	}
}
