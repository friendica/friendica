<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Security\TwoFactor\Model;

use Friendica\Feature\Auth\TwoFactor\Model\TrustedBrowser;
use Friendica\Test\MockedTestCase;
use Friendica\Base\Util\DateTimeFormat;
use Friendica\Base\Util\Strings;

class TrustedBrowserTest extends MockedTestCase
{
	public function test__construct(): void
	{
		$hash = Strings::getRandomHex();

		$trustedBrowser = new TrustedBrowser(
			$hash,
			1042,
			'PHPUnit',
			true,
			DateTimeFormat::utcNow(),
		);

		$this->assertEquals($hash, $trustedBrowser->cookie_hash);
		$this->assertEquals(1042, $trustedBrowser->uid);
		$this->assertEquals('PHPUnit', $trustedBrowser->user_agent);
		$this->assertTrue($trustedBrowser->trusted);
		$this->assertNotEmpty($trustedBrowser->created);
	}

	public function testRecordUse(): void
	{
		$hash = Strings::getRandomHex();
		$past = DateTimeFormat::utc('now - 5 minutes');

		$trustedBrowser = new TrustedBrowser(
			$hash,
			1042,
			'PHPUnit',
			true,
			$past,
			$past,
		);

		$trustedBrowser->recordUse();

		$this->assertEquals($past, $trustedBrowser->created);
		$this->assertGreaterThan($past, $trustedBrowser->last_used);
	}
}
