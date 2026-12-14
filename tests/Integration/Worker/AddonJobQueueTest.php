<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Worker;

use Friendica\Addon\BackgroundJobs;
use Friendica\Core\Worker;
use Friendica\DI;
use Friendica\Service\Addon\AddonJobQueue;
use Friendica\Test\FixtureTestCase;

class AddonJobQueueTest extends FixtureTestCase
{
	protected function setUp(): void
	{
		parent::setUp();
		DI::dba()->delete('workerqueue', ['done' => false]);
	}

	public function testAddQueuesAnAddonJob(): void
	{
		(new AddonJobQueue('helloaddon'))->add('greet', ['World'], BackgroundJobs::PRIORITY_LOW);

		$job = DI::dba()->selectFirst('workerqueue', ['priority', 'parameter'], ['command' => 'AddonJob']);

		self::assertSame(Worker::PRIORITY_LOW, (int) $job['priority']);
		self::assertSame(['helloaddon', 'greet', ['World']], json_decode((string) $job['parameter'], true));
	}

	public function testArgumentsThatCanNotBeEncodedAreRejected(): void
	{
		$this->expectException(\JsonException::class);

		(new AddonJobQueue('helloaddon'))->add('greet', ["\xB1\x31"]);
	}
}
