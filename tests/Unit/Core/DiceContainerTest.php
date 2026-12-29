<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core;

use Friendica\Core\Container;
use Friendica\Core\DiceContainer;
use Friendica\Service\Addon\AddonManager;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

class DiceContainerTest extends TestCase
{
	public function testFromBasePathReturnsContainer(): void
	{
		$root = vfsStream::setup('friendica', null, [
			'static' => [
				'dependencies.config.php' => '<?php return [];',
			],
		]);

		$container = DiceContainer::fromBasePath($root->url());

		$this->assertInstanceOf(Container::class, $container); // @phpstan-ignore method.alreadyNarrowedType
	}

	public function testCreateReturnsObject(): void
	{
		$root = vfsStream::setup('friendica', null, [
			'static' => [
				'dependencies.config.php' => <<< PHP
					<?php return [
						\Psr\Log\LoggerInterface::class => [
							'instanceOf' => \Psr\Log\NullLogger::class,
						],
					];
					PHP,
			],
		]);

		$container = DiceContainer::fromBasePath($root->url());

		$this->assertInstanceOf(NullLogger::class, $container->create(LoggerInterface::class));
	}

	public function testItHasAClassItCanBuild(): void
	{
		$container = $this->coreContainer();

		$this->assertTrue($container->has(NullLogger::class));
	}

	public function testItHasAnInterfaceWithARule(): void
	{
		$container = $this->coreContainer();

		$this->assertTrue($container->has(LoggerInterface::class));
	}

	public function testItHasEveryServiceAnAddonMayRequest(): void
	{
		$container = $this->coreContainer();

		foreach (AddonManager::SERVICES as $service) {
			$this->assertTrue($container->has($service), $service);
		}
	}

	public function testItHasNoInterfaceWithoutARule(): void
	{
		$container = $this->coreContainer();

		$this->assertFalse($container->has(\Countable::class));
	}

	public function testItHasNothingForAnUnknownName(): void
	{
		$container = $this->coreContainer();

		$this->assertFalse($container->has('Friendica\\Unknown'));
	}

	public function testItHasNoInterfaceWhoseRuleNamesAMissingClass(): void
	{
		$container = $this->coreContainer();

		$container->addRule(\Countable::class, ['instanceOf' => 'Friendica\\Unknown']);

		$this->assertFalse($container->has(\Countable::class));
	}

	private function coreContainer(): DiceContainer
	{
		return DiceContainer::fromBasePath(dirname(__DIR__, 3));
	}
}
