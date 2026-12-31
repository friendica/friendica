<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Content\ProfileTheme;

use Friendica\AppHelper;
use Friendica\Content\ProfileTheme\BlogAccess;
use Friendica\Content\ProfileTheme\Repository\Themes;
use Friendica\Core\Config\Capability\IManageConfigValues;
use Friendica\Core\PConfig\Capability\IManagePersonalConfigValues;
use Friendica\Core\Session\Capability\IHandleUserSessions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BlogAccessTest extends TestCase
{
	private const OWNER = ['uid' => 42, 'account_removed' => 0, 'hidewall' => 0];

	private function createAccess(bool $enabled, bool $blockPublic, bool $authenticated): BlogAccess
	{
		$pConfig = self::createStub(IManagePersonalConfigValues::class);
		$pConfig->method('get')->willReturn($enabled ? 'default' : '');

		$config = self::createStub(IManageConfigValues::class);
		$config->method('get')->willReturn($blockPublic);

		$appHelper = self::createStub(AppHelper::class);
		$appHelper->method('getBasePath')->willReturn(dirname(__DIR__, 4));

		$session = self::createStub(IHandleUserSessions::class);
		$session->method('isAuthenticated')->willReturn($authenticated);

		return new BlogAccess(new Themes($appHelper, $pConfig), $config, $session);
	}

	public static function dataAvailable(): array
	{
		return [
			'enabled'                    => [true, true, false, false, []],
			'disabled'                   => [false, false, false, true, []],
			'removed account'            => [false, true, false, true, ['account_removed' => 1]],
			'blocked public, guest'      => [false, true, true, false, []],
			'blocked public, known user' => [true, true, true, true, []],
			'hidden profile, guest'      => [false, true, false, false, ['hidewall' => 1]],
			'hidden profile, known user' => [true, true, false, true, ['hidewall' => 1]],
		];
	}

	#[DataProvider('dataAvailable')]
	public function testIsAvailable(bool $expected, bool $enabled, bool $blockPublic, bool $authenticated, array $owner): void
	{
		self::assertSame($expected, $this->createAccess($enabled, $blockPublic, $authenticated)->isAvailable($owner + self::OWNER));
	}
}
