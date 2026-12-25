<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core\Addon;

use Friendica\Base\Util\Strings;
use Friendica\Delivery\Content\Pager;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Every test needs its own process, an alias can't be removed again.
 */
class LegacyClassAliasesTest extends TestCase
{
	/**
	 * PHP doesn't autoload the names in type checks.
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testTypeChecksWithOldNameAcceptNewInstance(): void
	{
		$pager = (new \ReflectionClass(Pager::class))->newInstanceWithoutConstructor();

		$parameter  = static fn (\Friendica\Content\Pager $pager): object => $pager;
		$return     = static fn (object $pager): \Friendica\Content\Pager => $pager;
		$instanceof = static fn (object $pager): bool => $pager instanceof \Friendica\Content\Pager;

		self::assertSame($pager, $parameter($pager));
		self::assertSame($pager, $return($pager));
		self::assertTrue($instanceof($pager));
	}

	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testStaticUseOfOldNameTriggersDeprecation(): void
	{
		// The new class is loaded already, the old name must still trigger the notice.
		self::assertTrue(class_exists(Strings::class));

		$messages = [];
		set_error_handler(static function (int $level, string $message) use (&$messages): bool {
			$messages[] = $message;

			return true;
		}, E_USER_DEPRECATED);

		try {
			$reflection = new \ReflectionClass('Friendica\\Util\\Strings');
		} finally {
			restore_error_handler();
		}

		self::assertSame(Strings::class, $reflection->getName());
		self::assertSame(['Friendica\\Util\\Strings is deprecated, use ' . Strings::class], $messages);
	}
}
