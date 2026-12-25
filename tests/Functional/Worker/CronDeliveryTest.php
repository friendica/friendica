<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Worker;

use Friendica\Base\Queue\Cron;
use Friendica\DI;
use Friendica\Domain\Post\ItemURI;
use Friendica\Test\FixtureTestCase;

final class CronDeliveryTest extends FixtureTestCase
{
	private const SHARED   = 'https://shared.example/inbox';
	private const PERSONAL = 'https://personal.example/inbox';

	public function testOnlySharedInboxesAreDeliveredDirectly(): void
	{
		DI::dba()->insert('gserver', ['id' => 1, 'url' => 'https://shared.example', 'nurl' => 'http://shared.example', 'network' => 'apub', 'failed' => false, 'next_contact' => '2099-01-01 00:00:00']);

		foreach ([self::SHARED => true, self::PERSONAL => false] as $inbox => $shared) {
			DI::dba()->insert('inbox-status', ['url' => $inbox, 'gsid' => 1, 'shared' => $shared]);
			DI::dba()->insert('post-delivery', ['uri-id' => 20001, 'inbox-id' => ItemURI::getIdByURI($inbox), 'uid' => 1042, 'command' => 'activity']);
		}

		(new \ReflectionMethod(Cron::class, 'deliverAPPosts'))->invoke(null);

		$queued = implode('', array_column(DI::dba()->selectToArray('workerqueue', ['parameter'], ['command' => 'APDelivery']), 'parameter'));

		self::assertStringContainsString('personal.example', $queued);
		self::assertStringNotContainsString('shared.example', $queued);
	}
}
