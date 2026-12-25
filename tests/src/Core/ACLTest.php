<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Friendica\Test\src\Core;

use Friendica\Domain\PermissionSet\ACL;
use Friendica\Test\FixtureTestCase;

class ACLTest extends FixtureTestCase
{
	/**
	 * Test the ACL::isValidContact() function.
	 *
	 * @return void
	 */
	public function testCheckAclInput(): void
	{
		$result = ACL::isValidContact('<aclstring>', 1042);
		self::assertFalse($result);
	}

	/**
	 * Test the ACL::isValidContact() function with an empty ACL string.
	 *
	 * @return void
	 */
	public function testCheckAclInputWithEmptyAclString(): void
	{
		$result = ACL::isValidContact('', 1042);
		self::assertTrue($result);
	}

	public function testContactIdWithTrailingCharactersIsInvalid(): void
	{
		self::assertTrue(ACL::isValidContact('<3042>', 1042));
		self::assertFalse(ACL::isValidContact('<3042abc>', 1042));
	}

	public function testOwnCircleIsValid(): void
	{
		self::assertTrue(ACL::isValidCircle('<701><702>', 1042));
	}

	public function testForeignOrMalformedCircleIsInvalid(): void
	{
		self::assertFalse(ACL::isValidCircle('<701>', 1043));
		self::assertFalse(ACL::isValidCircle('<701abc>', 1042));
	}
}
