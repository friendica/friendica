<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Integration\Console;

use Friendica\Base\App\Mode;
use Friendica\Delivery\Console\JetstreamDaemon;
use Friendica\Base\Addon\AddonHelper;
use Friendica\Base\Config\Capability\IManageConfigValues;
use Friendica\Base\KeyValueStorage\Capability\IManageKeyValuePairs;
use Friendica\Delivery\Protocol\ATProtocol\Jetstream;
use Friendica\Base\System\Daemon as SysDaemon;
use Friendica\Test\FixtureTestCase;
use Friendica\Test\Util\Intercept;
use PHPUnit\Framework\Attributes\DataProvider;

class JetstreamDaemonConsoleTest extends FixtureTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		Intercept::setUp();
	}

	public static function dataStart(): array
	{
		return [
			'background'   => [['start'], false],
			'short option' => [['start', '-f'], true],
			'long option'  => [['start', '--foreground'], true],
		];
	}

	#[DataProvider('dataStart')]
	public function testStartPassesForeground(array $arguments, bool $foreground): void
	{
		$config = $this->createStub(IManageConfigValues::class);
		$config->method('get')->willReturn('/tmp/jetstream-test.pid');

		$addonHelper = $this->createStub(AddonHelper::class);
		$addonHelper->method('isAddonEnabled')->willReturn(true);

		$daemon = $this->createMock(SysDaemon::class);
		$daemon->expects(self::once())->method('start')->with(self::isCallable(), self::identicalTo($foreground))->willReturn(true);

		$console = new JetstreamDaemon(
			$this->createStub(Mode::class),
			$config,
			$this->createStub(IManageKeyValuePairs::class),
			$daemon,
			$this->createStub(Jetstream::class),
			$addonHelper,
			['console.php', ...$arguments],
		);

		Intercept::reset();
		self::assertSame(0, $console->execute(), Intercept::$cache);
	}
}
