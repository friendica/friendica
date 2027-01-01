<?php

// Copyright (C) 2010-2027, the Friendica project
// SPDX-FileCopyrightText: 2010-2027 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Protocol;

use Friendica\Model\Contact;
use Friendica\Protocol\Delivery;
use Friendica\Test\FixtureTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

class DeliveryMailAddressTest extends FixtureTestCase
{
	public static function dataMailAddress(): array
	{
		$from    = ['from' => [['mailbox' => 'bob', 'host' => 'mail.example']]];
		$replyTo = $from + ['reply_to' => [['mailbox' => 'reply', 'host' => 'mail.example']]];

		return [
			'reply to a mailing list'         => [Contact::TYPE_COMMUNITY, ['object' => json_encode($replyTo)], 'contact@mail.example'],
			'reply to a person with reply-to' => [Contact::TYPE_PERSON, ['object' => json_encode($replyTo)], 'reply@mail.example'],
			'reply to a person'               => [Contact::TYPE_PERSON, ['object' => json_encode($from)], 'bob@mail.example'],
			'new post'                        => [Contact::TYPE_PERSON, [], 'contact@mail.example'],
		];
	}

	#[DataProvider('dataMailAddress')]
	public function testGetMailAddress(int $contactType, array $parent, string $expected): void
	{
		$contact = ['addr' => 'contact@mail.example', 'contact-type' => $contactType];

		self::assertSame($expected, (new ReflectionMethod(Delivery::class, 'getMailAddress'))->invoke(null, $contact, $parent));
	}
}
