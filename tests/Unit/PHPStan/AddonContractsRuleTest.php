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

	public function testBuiltInsAndImportedNamespacesOfTheContractsAreAllowed(): void
	{
		$this->analyse([self::FIXTURES . '/newkind/builtins.php'], [
			['Addons with a bootstrap.php must not call getallheaders().', 19],
		]);
	}

	public function testReadingTheRequestAndConstantsOfTheCoreAreReported(): void
	{
		// Stands for a constant the core defines while it runs
		if (!defined('FRIENDICA_TEST_CONSTANT')) {
			define('FRIENDICA_TEST_CONSTANT', 1);
		}

		$this->analyse([self::FIXTURES . '/newkind/request.php'], [
			['Addons with a bootstrap.php must not call filter_input().', 14],
			['Addons with a bootstrap.php must not call filter_input_array().', 15],
			['Addons with a bootstrap.php must not use the constant FRIENDICA_TEST_CONSTANT of the core.', 17],
		]);
	}

	public function testAFolderNamedAddonInsideAnAddonDoesNotHideItsFiles(): void
	{
		$this->analyse([self::FIXTURES . '/newkind/src/addon/sub/nested.php'], [
			['Addons with a bootstrap.php must not use exit or die.', 14],
		]);
	}

	public function testEverythingElseIsReported(): void
	{
		$prefix = 'Addons with a bootstrap.php ';

		$this->analyse([self::FIXTURES . '/newkind/forbidden.php'], [
			[$prefix . 'may only use Friendica\\Contracts, not Friendica\\DI.', 12],
			[$prefix . 'may only use the released third-party interfaces, not GuzzleHttp\\Client.', 13],
			[$prefix . 'must not use the global keyword.', 17],
			[$prefix . 'must not call GuzzleHttp\\describe_type(), it is no function of the addon or of PHP.', 20],
			[$prefix . 'must not use $_GET.', 20],
			[$prefix . 'must not use $_SERVER.', 21],
			[$prefix . 'must not use $GLOBALS.', 21],
			[$prefix . 'must not call header().', 22],
			[$prefix . 'must not call setcookie().', 23],
			[$prefix . 'must not call http_response_code().', 24],
			[$prefix . 'must not call session_start().', 25],
			[$prefix . 'must not use exit or die.', 26],
			[$prefix . 'must not use exit or die.', 31],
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
