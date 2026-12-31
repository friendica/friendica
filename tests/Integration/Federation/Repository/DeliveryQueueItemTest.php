<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Federation\Repository;

use Friendica\Database\DBA;
use Friendica\Federation\Repository\DeliveryQueueItem;
use Friendica\Test\FixtureTestCase;

final class DeliveryQueueItemTest extends FixtureTestCase
{
	private function createServer(): int
	{
		$url = 'https://' . uniqid() . '.example';
		DBA::insert('gserver', ['url' => $url, 'nurl' => $url]);
		return DBA::lastInsertId();
	}

	private function queueDelivery(int $gsid, int $failed): void
	{
		DBA::insert('item-uri', ['uri' => 'https://friendica.local/objects/' . uniqid()]);
		DBA::insert('delivery-queue', ['gsid' => $gsid, 'uri-id' => DBA::lastInsertId(), 'failed' => $failed]);
	}

	public function testAggregatesTheHighestFailureCountPerServer(): void
	{
		$first  = $this->createServer();
		$second = $this->createServer();
		$this->queueDelivery($first, 1);
		$this->queueDelivery($first, 4);
		$this->queueDelivery($first, 2);
		$this->queueDelivery($second, 0);

		$failed = [];
		foreach ($this->dice->create(DeliveryQueueItem::class)->selectAggregateByServerId() as $aggregate) {
			$failed[$aggregate->targetServerId] = $aggregate->failed;
		}

		self::assertEqualsCanonicalizing([$first => 4, $second => 0], $failed);
		self::assertSame(4, $failed[$first]);
	}

	public function testAggregatesNothingForAnEmptyQueue(): void
	{
		self::assertCount(0, $this->dice->create(DeliveryQueueItem::class)->selectAggregateByServerId());
	}
}
