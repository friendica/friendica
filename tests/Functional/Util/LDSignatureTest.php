<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Functional\Util;

use Friendica\Database\DBA;
use Friendica\Model\ItemURI;
use Friendica\Test\FixtureTestCase;
use Friendica\Util\DateTimeFormat;
use Friendica\Util\LDSignature;

class LDSignatureTest extends FixtureTestCase
{
	private const URL = 'https://192.0.2.10/users/alice';

	public function testSignerIsTheStoredActor(): void
	{
		$key = openssl_pkey_new(['private_key_bits' => 2048]);
		openssl_pkey_export($key, $privateKey);
		$alias = 'https://192.0.2.10/@alice';

		DBA::insert('apcontact', [
			'url'     => self::URL,
			'uri-id'  => ItemURI::getIdByURI(self::URL),
			'type'    => 'Person',
			'inbox'   => self::URL . '/inbox',
			'alias'   => $alias,
			'pubkey'  => openssl_pkey_get_details($key)['key'],
			'updated' => DateTimeFormat::utcNow(),
		]);

		$sign = static fn (string $actor): array => LDSignature::sign([
			'@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
			'id'       => self::URL . '/likes/1',
			'type'     => 'Like',
			'actor'    => $actor,
			'object'   => 'https://192.0.2.20/objects/1',
		], ['uprvkey' => $privateKey, 'url' => self::URL]);

		self::assertSame(self::URL, LDSignature::getSigner($sign(self::URL)));
		self::assertFalse(LDSignature::getSigner($sign($alias)));
	}
}
