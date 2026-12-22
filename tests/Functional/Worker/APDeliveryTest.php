<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Worker;

use Friendica\DI;
use Friendica\Network\HTTPClient\Capability\ICanSendHttpRequests;
use Friendica\Protocol\Delivery;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\RecordingHttpClient;
use Friendica\Worker\APDelivery;
use PHPUnit\Framework\Attributes\DataProvider;

final class APDeliveryTest extends FixtureTestCase
{
	private const INBOX = 'https://remote.example/inbox';
	private const UID   = 1042;

	private RecordingHttpClient $client;

	protected function setUp(): void
	{
		parent::setUp();

		$this->dice = $this->dice->addRule(ICanSendHttpRequests::class, ['instanceOf' => RecordingHttpClient::class]);
		DI::init($this->dice, true);

		$client = DI::httpClient();
		self::assertInstanceOf(RecordingHttpClient::class, $client);
		$this->client = $client;
	}

	/** @return array<string, array{string, string}> */
	public static function commandWithoutPostProvider(): array
	{
		return [
			'profile update'  => [Delivery::PROFILEUPDATE, 'Update'],
			'account removal' => [Delivery::REMOVAL, 'Delete'],
		];
	}

	#[DataProvider('commandWithoutPostProvider')]
	public function testCommandWithoutPostIsDelivered(string $command, string $activityType): void
	{
		APDelivery::execute($command, 0, self::INBOX, self::UID);

		self::assertSame([self::INBOX], array_keys($this->client->posts));
		self::assertSame([$activityType], array_column($this->client->posts[self::INBOX], 'type'));
	}
}
