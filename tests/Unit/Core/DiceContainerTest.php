<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Test\Unit\Core;

use Friendica\Core\Container;
use Friendica\Core\DiceContainer;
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
		$this->assertTrue($this->containerWithRules()->has(NullLogger::class));
	}

	public function testItHasAnInterfaceWithARule(): void
	{
		$this->assertTrue($this->containerWithRules()->has(LoggerInterface::class));
	}

	public function testItHasNoInterfaceWithoutARule(): void
	{
		$this->assertFalse($this->containerWithRules()->has(\Countable::class));
	}

	public function testItHasNothingForAnUnknownName(): void
	{
		$this->assertFalse($this->containerWithRules()->has('Friendica\\Unknown'));
	}

	public function testItHasNoInterfaceWhoseRuleNamesAMissingClass(): void
	{
		$container = $this->containerWithRules();
		$container->addRule(\Countable::class, ['instanceOf' => 'Friendica\\Unknown']);

		$this->assertFalse($container->has(\Countable::class));
	}

	private function containerWithRules(): DiceContainer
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

		return DiceContainer::fromBasePath($root->url());
	}
}
