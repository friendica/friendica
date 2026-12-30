<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\PHPStan;

use Friendica\Test\PHPStan\AddonContractsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<AddonContractsRule>
 */
class AddonContractsRuleTest extends RuleTestCase
{
	private const FIXTURES = __DIR__ . '/../../Fixtures/PHPStan/addon';

	protected function getRule(): Rule
	{
		return new AddonContractsRule(self::createReflectionProvider());
	}

	public function testContractsReleasedInterfacesAndOwnLibrariesAreAllowed(): void
	{
		$this->analyse([self::FIXTURES . '/newkind/allowed.php'], []);
	}

	public function testEverythingElseIsReported(): void
	{
		$prefix = 'Addons with a bootstrap.php ';

		$this->analyse([self::FIXTURES . '/newkind/forbidden.php'], [
			[$prefix . 'may only use Friendica\\Contracts, not Friendica\\DI.', 10],
			[$prefix . 'may only use the released third-party interfaces, not GuzzleHttp\\Client.', 11],
			[$prefix . 'must not use the global keyword.', 15],
			[$prefix . 'must not call GuzzleHttp\\describe_type(), it is no function of the addon or of PHP.', 18],
			[$prefix . 'must not use $_GET.', 18],
			[$prefix . 'must not use $_SERVER.', 19],
			[$prefix . 'must not use $GLOBALS.', 19],
			[$prefix . 'must not call header().', 20],
			[$prefix . 'must not call setcookie().', 21],
			[$prefix . 'must not call http_response_code().', 22],
			[$prefix . 'must not call session_start().', 23],
			[$prefix . 'must not use exit or die.', 24],
			[$prefix . 'must not use exit or die.', 29],
		]);
	}

	public function testAnAddonWithoutBootstrapIsNotChecked(): void
	{
		$this->analyse([self::FIXTURES . '/oldkind/forbidden.php'], []);
	}

	public function testEveryReleasedPackageIsADirectRequirement(): void
	{
		$composer = json_decode((string) file_get_contents(__DIR__ . '/../../../composer.json'), true);

		foreach (array_keys(AddonContractsRule::RELEASED_PACKAGES) as $package) {
			self::assertArrayHasKey($package, $composer['require'], $package);
		}
	}
}
