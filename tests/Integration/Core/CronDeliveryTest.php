<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Core;

use Friendica\Core\Worker;
use Friendica\Core\Worker\Cron;
use Friendica\Database\DBA;
use Friendica\Model\ItemURI;
use Friendica\Model\Post\Delivery;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;

final class CronDeliveryTest extends FixtureTestCase
{
	private const UID = 1042;

	private function queueDelivery(string $inbox, int $failed): void
	{
		$uriId = ItemURI::getIdByURI('https://friendica.local/objects/' . uniqid());
		Delivery::add($uriId, self::UID, $inbox, DateTimeFormat::utcNow(), 'Create', []);
		DBA::update('post-delivery', ['failed' => $failed], ['uri-id' => $uriId]);
	}

	public function testEveryInboxIsQueuedOnceWithThePriorityOfItsHighestFailureCount(): void
	{
		$this->queueDelivery('https://first.example/inbox', 0);
		$this->queueDelivery('https://second.example/inbox', 1);
		$this->queueDelivery('https://second.example/inbox', 4);

		(new \ReflectionMethod(Cron::class, 'deliverAPPosts'))->invoke(null);

		$priorities = [];
		foreach (DBA::selectToArray('workerqueue', ['parameter', 'priority'], ['command' => 'APDelivery']) as $job) {
			$priorities[json_decode((string) $job['parameter'], true)[2]][] = (int) $job['priority'];
		}
		ksort($priorities);

		self::assertSame([
			'https://first.example/inbox'  => [Worker::PRIORITY_HIGH],
			'https://second.example/inbox' => [Worker::PRIORITY_MEDIUM],
		], $priorities);
	}
}
