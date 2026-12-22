<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Worker;

use Friendica\Protocol\Delivery;
use Friendica\Worker\APDelivery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class APDeliveryTest extends TestCase
{
	public static function dataQueueRun(): array
	{
		return [
			'bulk delivery'       => ['', 0, true],
			'post without uri-id' => [Delivery::POST, 0, true],
			'post with uri-id'    => [Delivery::POST, 20001, false],
			'profile update'      => [Delivery::PROFILEUPDATE, 0, false],
			'account removal'     => [Delivery::REMOVAL, 0, false],
			'contact suggestion'  => [Delivery::SUGGESTION, 0, false],
			'mail with uri-id'    => [Delivery::MAIL, 20001, false],
		];
	}

	/**
	 * Profile updates, account removals and suggestions are queued without an URI-ID.
	 * They must be delivered directly instead of only processing the "post-delivery" queue of the inbox.
	 */
	#[DataProvider('dataQueueRun')]
	public function testIsQueueRun(string $cmd, int $uri_id, bool $expected): void
	{
		$this->assertSame($expected, (new \ReflectionMethod(APDelivery::class, 'isQueueRun'))->invoke(null, $cmd, $uri_id));
	}
}
